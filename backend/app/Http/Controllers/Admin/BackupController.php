<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CatalogExporter;

class BackupController extends Controller
{
    public function __invoke(CatalogExporter $exporter)
    {
        $json = $exporter->toBackup();

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, 'catalog.json', ['Content-Type' => 'application/json; charset=utf-8']);
    }
}
