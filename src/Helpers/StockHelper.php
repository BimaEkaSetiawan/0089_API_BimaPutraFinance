<?php

declare(strict_types=1);

namespace App\Helpers;

use PDO;

/**
 * Helper perhitungan stok dinamis (REQ-STK-01).
 * Stok per grade = SUM(pembelian.jumlah) - SUM(penjualan.jumlah).
 */
final class StockHelper
{
    public static function getProductStock(PDO $pdo, int $produkId, ?string $upToDate = null): float
    {
        if ($upToDate !== null) {
            $stmt = $pdo->prepare(
                'SELECT
                    COALESCE((SELECT SUM(jumlah) FROM pembelian WHERE produk_id = :id1 AND tanggal <= :d1), 0)
                    - COALESCE((SELECT SUM(jumlah) FROM penjualan WHERE produk_id = :id2 AND tanggal <= :d2), 0) AS stok'
            );
            $stmt->execute([
                ':id1' => $produkId,
                ':d1' => $upToDate,
                ':id2' => $produkId,
                ':d2' => $upToDate,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT
                    COALESCE((SELECT SUM(jumlah) FROM pembelian WHERE produk_id = :id1), 0)
                    - COALESCE((SELECT SUM(jumlah) FROM penjualan WHERE produk_id = :id2), 0) AS stok'
            );
            $stmt->execute([
                ':id1' => $produkId,
                ':id2' => $produkId,
            ]);
        }

        return round((float) $stmt->fetchColumn(), 2);
    }

    /**
     * @return array<int, array{produkId: int, nama: string, stok: float}>
     */
    public static function getAllStocks(PDO $pdo, ?string $upToDate = null): array
    {
        if ($upToDate !== null) {
            $sql = 'SELECT
                        p.id,
                        p.nama,
                        COALESCE(pb.total_beli, 0) - COALESCE(pj.total_jual, 0) AS stok
                    FROM produk p
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_beli
                        FROM pembelian
                        WHERE tanggal <= :d1
                        GROUP BY produk_id
                    ) pb ON pb.produk_id = p.id
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_jual
                        FROM penjualan
                        WHERE tanggal <= :d2
                        GROUP BY produk_id
                    ) pj ON pj.produk_id = p.id
                    ORDER BY p.id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':d1' => $upToDate, ':d2' => $upToDate]);
        } else {
            $sql = 'SELECT
                        p.id,
                        p.nama,
                        COALESCE(pb.total_beli, 0) - COALESCE(pj.total_jual, 0) AS stok
                    FROM produk p
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_beli
                        FROM pembelian
                        GROUP BY produk_id
                    ) pb ON pb.produk_id = p.id
                    LEFT JOIN (
                        SELECT produk_id, SUM(jumlah) AS total_jual
                        FROM penjualan
                        GROUP BY produk_id
                    ) pj ON pj.produk_id = p.id
                    ORDER BY p.id ASC';
            $stmt = $pdo->query($sql);
        }

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = [
                'produkId' => (int) $row['id'],
                'nama' => (string) $row['nama'],
                'stok' => round((float) $row['stok'], 2),
            ];
        }

        return $items;
    }

    public static function formatKg(float $value): string
    {
        $rounded = round($value, 2);
        if (fmod($rounded, 1.0) === 0.0) {
            return (string) (int) $rounded;
        }

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }
}
