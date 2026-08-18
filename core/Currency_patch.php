<?php
/**
 * Currency helper addition for Phase 6
 *
 * Add the getActive() method to your existing core/Currency.php class.
 * This method is used by sales create forms to populate currency dropdowns.
 *
 * INSTRUCTIONS:
 * Open accounting/core/Currency.php and add the following static method
 * inside the Currency class, before the closing brace.
 */

/*
    // Add this method to your Currency class in core/Currency.php:

    public static function getActive(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT id, code, name, symbol FROM currencies
             WHERE company_id = ? OR company_id IS NULL
             ORDER BY is_default DESC, code ASC',
            [$companyId]
        );
    }
*/

// ----------------------------------------------------------------
// STANDALONE FALLBACK (if you prefer a separate helper file):
// Include this file wherever Currency::getActive() is needed
// until you patch core/Currency.php
// ----------------------------------------------------------------

if (!method_exists('Currency', 'getActive')) {
    /**
     * Temporary helper to get active currencies.
     * Remove once core/Currency.php is patched.
     */
    function getCurrencies(int $companyId): array {
        return Database::fetchAll(
            'SELECT id, code, name, symbol FROM currencies ORDER BY code',
            []
        );
    }
}
