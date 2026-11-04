<?php

namespace App\Console\Commands;

use App\Services\GoogleSheetsSyncService;
use Google\Service\Exception as GoogleException;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class CheckGoogleSheets extends Command
{
    protected $signature = 'sinag:sheets-check';

    protected $description = 'Authenticate with Google Sheets and verify the SINAG spreadsheet';

    public function handle(GoogleSheetsSyncService $service): int
    {
        try {
            $service->check();
            $this->info('Google Sheets check passed: worksheets, headers, and a Sync Logs test row are ready.');

            return self::SUCCESS;
        } catch (GoogleException $exception) {
            $status = $exception->getCode();
            if ($status === 403) {
                $email = $this->serviceAccountEmail();
                $this->error('Google Sheets returned 403. Share the spreadsheet with the service-account email: '.($email ?? 'unavailable'));
            } elseif ($status === 404) {
                $this->error('Google Sheets returned 404. Check GOOGLE_SHEET_ID.');
            } else {
                $this->error('Google Sheets API error ('.$status.'): '.$exception->getMessage());
            }

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function serviceAccountEmail(): ?string
    {
        $path = config('services.google_sheets.credentials_path');
        if (! $path) {
            return null;
        }

        $path = str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
        if (! is_file($path)) {
            throw new RuntimeException('Google credentials file not found: '.$path);
        }

        $credentials = json_decode((string) file_get_contents($path), true);

        return is_array($credentials) ? ($credentials['client_email'] ?? null) : null;
    }
}
