<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Request;
use App\Core\Response;
use App\Helpers\StockHelper;

/**
 * Controller Stok Otomatis per Grade (REQ-STK-01 sampai REQ-STK-04).
 */
final class StokController
{
    public function index(Request $request): void
    {
        $pdo = Database::getConnection();
        $items = StockHelper::getAllStocks($pdo);

        $total = 0.0;
        foreach ($items as $item) {
            $total += $item['stok'];
        }

        Response::json([
            'total' => round($total, 2),
            'items' => $items,
        ]);
    }
}
