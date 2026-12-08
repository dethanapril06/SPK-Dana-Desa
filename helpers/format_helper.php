<?php

/**
 * Format angka desimal, membuang nol di belakang koma yang tidak perlu.
 *
 * Contoh:
 *   formatAngka(5.00)      -> "5"
 *   formatAngka(4.50)      -> "4.5"
 *   formatAngka(4.1234, 4) -> "4.1234"
 *   formatAngka(0.3300, 4) -> "0.33"
 *   formatAngka(null)      -> "-"
 */
function formatAngka($num, $decimals = 2)
{
    if ($num === null || $num === '') {
        return '-';
    }
    $formatted = number_format((float)$num, $decimals, '.', '');
    if (strpos($formatted, '.') !== false) {
        $formatted = rtrim($formatted, '0');
        $formatted = rtrim($formatted, '.');
    }
    return $formatted;
}

function formatAngkaRapi($num, int $decimals = 2, string $decimalSeparator = '.', string $thousandsSeparator = ','): string
{
    if ($num === null || $num === '') {
        return '-';
    }

    $formatted = number_format((float)$num, $decimals, $decimalSeparator, $thousandsSeparator);
    if ($decimals > 0) {
        $formatted = rtrim($formatted, '0');
        if (substr($formatted, -strlen($decimalSeparator)) === $decimalSeparator) {
            $formatted = substr($formatted, 0, -strlen($decimalSeparator));
        }
    }

    return $formatted;
}
