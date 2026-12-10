<?php
/**
 * VeloRent Stage 6 Non-Personal Rental History CSV Export (Admin Only, POST + CSRF)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics-repository.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vr_redirect('admin/analytics.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Export rejected: invalid or expired security token.',
    ];
    vr_redirect('admin/analytics.php');
}

try {
    $pdo  = getDBConnection();
    $rows = vr_analytics_export_anonymized_bookings($pdo);

    $csvCell = static function (mixed $val): string {
        $str = (string) ($val ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $str = "'" . $str;
        }
        return $str;
    };

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="velorent_rental_history_anonymized.csv"');
    header('X-Content-Type-Options: nosniff');

    $out = fopen('php://output', 'w');
    if ($out === false) {
        throw new RuntimeException('Unable to open output stream for CSV export.');
    }

    fputcsv($out, [
        'record_ref',
        'category_name',
        'category_slug',
        'pickup_city',
        'pickup_hub',
        'return_city',
        'pickup_date',
        'return_date',
        'total_days',
        'daily_rate_inr',
        'total_amount_inr',
        'booking_status',
        'booking_created_date',
    ]);

    foreach ($rows as $row) {
        fputcsv($out, [
            $csvCell($row['record_ref']),
            $csvCell($row['category_name']),
            $csvCell($row['category_slug']),
            $csvCell($row['pickup_city']),
            $csvCell($row['pickup_hub']),
            $csvCell($row['return_city']),
            $csvCell($row['pickup_date']),
            $csvCell($row['return_date']),
            (int) $row['total_days'],
            number_format((float) $row['daily_rate'], 2, '.', ''),
            number_format((float) $row['total_amount'], 2, '.', ''),
            $csvCell($row['booking_status']),
            $csvCell($row['booking_created_date']),
        ]);
    }

    fclose($out);
    exit;
} catch (Throwable $e) {
    vr_log_error('analytics_export', $e);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Unable to export rental history right now.',
    ];
    vr_redirect('admin/analytics.php');
}
