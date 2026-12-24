<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CatalogExporter;
use App\Services\Family\FamilyView;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function show(CatalogExporter $exporter, FamilyView $family): JsonResponse
    {
        $data = $exporter->forStore(live: true);
        // only while there is something of the sister shops to show: without it the store asks for nothing more and looks the same
        if ($family->forStore()['on']) {
            $data['settings']['family'] = true;
        }

        return response()->json($data, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=60');
    }
}
