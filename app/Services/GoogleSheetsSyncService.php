<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\Transaction;
use DateTimeInterface;
use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\Request as SheetsRequest;
use Google\Service\Sheets\ValueRange;
use RuntimeException;

class GoogleSheetsSyncService
{
    private const HEADERS = [
        'Assets' => ['asset UUID', 'code', 'name', 'category', 'total quantity', 'available quantity', 'borrowed quantity', 'location', 'condition', 'QR token', 'updated_at', 'maintenance quantity', 'damaged quantity'],
        'Transactions' => ['transaction UUID', 'asset UUID', 'asset code/name', 'type', 'quantity', 'borrower', 'processed by', 'date', 'return date', 'status'],
        'Categories' => ['id', 'created_by', 'name', 'description', 'created_at', 'updated_at'],
        'Maintenance' => ['id', 'asset_id', 'reported_by', 'title', 'description', 'status', 'cost', 'resolved_at', 'created_at', 'updated_at'],
        'Audit Logs' => ['id', 'user_id', 'action', 'auditable_type', 'auditable_id', 'metadata', 'created_at', 'updated_at'],
        'Sync Logs' => ['event_id', 'entity_type', 'status', 'last_error', 'attempts', 'processed_at', 'created_at', 'updated_at'],
    ];

    public function __construct(private readonly ?Sheets $sheetsClient = null) {}

    public function sync(string $entityType, array $payload): void
    {
        $sheets = $this->googleClient();
        $spreadsheetId = config('services.google_sheets.spreadsheet_id');
        $this->ensureWorksheets($sheets, $spreadsheetId);

        if ($entityType === Asset::class) {
            $this->upsert($sheets, $spreadsheetId, 'Assets', $this->assetRow($payload));

            return;
        }

        if ($entityType === Transaction::class) {
            $this->appendIfMissing($sheets, $spreadsheetId, 'Transactions', $this->transactionRow($payload));

            return;
        }

        if ($entityType === Category::class) {
            $this->upsert($sheets, $spreadsheetId, 'Categories', $this->categoryRow($payload));

            return;
        }

        if ($entityType === MaintenanceRecord::class && isset($payload['asset'])) {
            $this->upsert($sheets, $spreadsheetId, 'Assets', $this->assetRow($payload['asset']));

            return;
        }

        throw new RuntimeException('Unsupported spreadsheet entity: '.$entityType);
    }

    private function googleClient(): Sheets
    {
        if ($this->sheetsClient) {
            return $this->sheetsClient;
        }

        $spreadsheetId = config('services.google_sheets.spreadsheet_id');
        $credentialsPath = config('services.google_sheets.credentials_path');
        $credentialsJson = config('services.google_sheets.credentials');
        if (! $spreadsheetId || (! $credentialsPath && ! $credentialsJson)) {
            throw new RuntimeException('Google Sheets is not configured.');
        }

        $client = new Client;
        $client->setApplicationName(config('app.name'));
        $client->setScopes([Sheets::SPREADSHEETS]);
        if ($credentialsPath) {
            $credentialsPath = str_starts_with($credentialsPath, DIRECTORY_SEPARATOR)
                ? $credentialsPath
                : base_path($credentialsPath);
            if (! is_file($credentialsPath)) {
                throw new RuntimeException('Google credentials file not found: '.$credentialsPath);
            }
            $client->setAuthConfig($credentialsPath);
        } else {
            $decoded = json_decode($credentialsJson, true);
            if (! is_array($decoded)) {
                throw new RuntimeException('GOOGLE_SERVICE_ACCOUNT_JSON must be a credentials file path or JSON object.');
            }
            $client->setAuthConfig($decoded);
        }

        return new Sheets($client);
    }

    private function ensureWorksheets(Sheets $sheets, string $spreadsheetId): void
    {
        $existing = collect($sheets->spreadsheets->get($spreadsheetId)->getSheets())
            ->map(fn ($sheet) => $sheet->getProperties()->getTitle());
        $requests = collect(array_keys(self::HEADERS))->reject(fn (string $title) => $existing->contains($title))
            ->map(fn (string $title) => new SheetsRequest(['addSheet' => ['properties' => ['title' => $title]]]))
            ->all();

        if ($requests !== []) {
            $sheets->spreadsheets->batchUpdate($spreadsheetId, new BatchUpdateSpreadsheetRequest(['requests' => $requests]));
        }

        foreach (self::HEADERS as $title => $headers) {
            $values = $sheets->spreadsheets_values->get($spreadsheetId, $title.'!1:1')->getValues() ?? [];
            $existingHeaders = $values[0] ?? [];
            $missingHeaders = array_values(array_diff($headers, $existingHeaders));
            if ($existingHeaders === [] || $missingHeaders !== []) {
                $mergedHeaders = array_values(array_unique(array_merge($existingHeaders, $missingHeaders)));
                $sheets->spreadsheets_values->update($spreadsheetId, $title.'!A1:'.$this->columnName(count($mergedHeaders)).'1', new ValueRange([
                    'values' => [$this->normalizeRow($mergedHeaders)],
                ]), ['valueInputOption' => 'RAW']);
            }
        }
    }

    private function upsert(Sheets $sheets, string $spreadsheetId, string $sheet, array $row): void
    {
        $range = $sheet.'!A:A';
        $values = $sheets->spreadsheets_values->get($spreadsheetId, $range)->getValues() ?? [];
        $rowNumber = null;
        foreach ($values as $index => $existing) {
            if (($existing[0] ?? null) === $row[0]) {
                $rowNumber = $index + 1;
                break;
            }
        }

        if ($rowNumber === null) {
            $sheets->spreadsheets_values->append($spreadsheetId, $sheet.'!A:Z', new ValueRange([
                'values' => [$this->normalizeRow($row)],
            ]), ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']);

            return;
        }

        $sheets->spreadsheets_values->update($spreadsheetId, $sheet.'!A'.$rowNumber.':Z'.$rowNumber, new ValueRange([
            'values' => [$this->normalizeRow($row)],
        ]), ['valueInputOption' => 'RAW']);
    }

    private function appendIfMissing(Sheets $sheets, string $spreadsheetId, string $sheet, array $row): void
    {
        $values = $sheets->spreadsheets_values->get($spreadsheetId, $sheet.'!A:A')->getValues() ?? [];
        foreach ($values as $existing) {
            if (($existing[0] ?? null) === $row[0]) {
                return;
            }
        }

        $sheets->spreadsheets_values->append($spreadsheetId, $sheet.'!A:Z', new ValueRange([
            'values' => [$this->normalizeRow($row)],
        ]), ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']);
    }

    private function assetRow(array $asset): array
    {
        return [
            $asset['id'], $asset['asset_code'], $asset['name'], $asset['category']['name'] ?? '',
            $asset['total_quantity'], $asset['available_quantity'], $asset['borrowed_quantity'],
            $asset['location'] ?? '', $asset['status'] ?? '', $asset['qr_token'], $asset['updated_at'] ?? '',
            $asset['maintenance_quantity'], $asset['damaged_quantity'],
        ];
    }

    private function transactionRow(array $transaction): array
    {
        return [
            $transaction['id'], $transaction['asset_id'],
            trim(($transaction['asset']['asset_code'] ?? '').' / '.($transaction['asset']['name'] ?? '')),
            $transaction['type'], $transaction['quantity'], $transaction['user']['name'] ?? '',
            $transaction['processor']['name'] ?? '', $transaction['created_at'] ?? '',
            $transaction['completed_at'] ?? '', $transaction['completed_at'] ? 'completed' : 'pending',
        ];
    }

    private function categoryRow(array $category): array
    {
        return [$category['id'] ?? '', $category['created_by'] ?? '', $category['name'] ?? '', $category['description'] ?? '', $category['created_at'] ?? '', $category['updated_at'] ?? ''];
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }

    public function check(): void
    {
        $sheets = $this->googleClient();
        $spreadsheetId = config('services.google_sheets.spreadsheet_id');
        $this->ensureWorksheets($sheets, $spreadsheetId);
        $row = ['check-'.now()->format('YmdHis'), 'check', 'synced', null, 1, now()->toIso8601String(), now()->toIso8601String(), now()->toIso8601String()];
        $sheets->spreadsheets_values->append($spreadsheetId, 'Sync Logs!A:Z', new ValueRange([
            'values' => [$this->normalizeRow($row)],
        ]), ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']);
    }

    private function normalizeRow(array $row): array
    {
        return array_values(array_map(function (mixed $value): string {
            if ($value === null) {
                return '';
            }

            if (is_bool($value)) {
                return $value ? 'TRUE' : 'FALSE';
            }

            if ($value instanceof DateTimeInterface) {
                return $value->format(DateTimeInterface::ATOM);
            }

            if (is_array($value) || is_object($value)) {
                return json_encode($value, JSON_THROW_ON_ERROR);
            }

            return (string) $value;
        }, $row));
    }
}
