<?php

namespace Tests\Feature;

use Tests\TestCase;

class OfflineMutationBoundaryTest extends TestCase
{
    public function test_asset_detail_uses_the_operations_service_for_mutations(): void
    {
        $source = file_get_contents(resource_path('js/views/AssetDetail.vue'));

        $this->assertIsString($source);
        $this->assertDoesNotMatchRegularExpression('/axios\\.(post|put|patch|delete)\\s*\\(/', $source);
    }
}
