<?php
/**
 * Currency — formatting, base currency, exchange rates
 */
class Currency
{
    private static array $cache = [];

    public static function getBase(int $companyId): ?array
    {
        if (!isset(self::$cache[$companyId])) {
            self::$cache[$companyId] = Database::fetchOne(
                'SELECT * FROM currencies WHERE company_id = ? AND is_base = 1 LIMIT 1',
                [$companyId]
            );
        }
        return self::$cache[$companyId];
    }

    public static function getActive(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM currencies WHERE company_id = ? AND is_active = 1 ORDER BY is_base DESC, code',
            [$companyId]
        );
    }

    /**
     * Format an amount using company's base currency settings.
     * Negative values are wrapped in parentheses (accounting style).
     */
    public static function format(float $amount, int $companyId, bool $accounting = false): string
    {
        $cur = self::getBase($companyId);
        if (!$cur) {
            return number_format($amount, 2);
        }

        $negative  = $amount < 0;
        $formatted = number_format(
            abs($amount),
            (int) $cur['decimal_places'],
            $cur['decimal_sep'],
            $cur['thousands_sep']
        );

        $result = $cur['symbol_position'] === 'before'
            ? $cur['symbol'] . $formatted
            : $formatted . ' ' . $cur['symbol'];

        if ($negative) {
            return $accounting ? '(' . $result . ')' : '-' . $result;
        }
        return $result;
    }

    /**
     * Format without currency symbol (plain number).
     */
    public static function formatNumber(float $amount, int $companyId): string
    {
        $cur = self::getBase($companyId);
        $dp  = $cur ? (int) $cur['decimal_places'] : 2;
        $ts  = $cur ? $cur['thousands_sep']  : ',';
        $ds  = $cur ? $cur['decimal_sep']    : '.';
        return number_format(abs($amount), $dp, $ds, $ts);
    }

    public static function symbol(int $companyId): string
    {
        $cur = self::getBase($companyId);
        return $cur ? $cur['symbol'] : '';
    }
}
