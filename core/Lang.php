<?php
/**
 * Lang — Multilingual support for AccounTree.
 *
 * Usage:
 *   Lang::load();                      // loads user's language
 *   __('invoice')                      // returns translated string
 *   __('welcome', ['name'=>'Ali'])      // with placeholders
 *   Lang::setLang('bn');               // switch language
 */
class Lang
{
    private static array  $strings  = [];
    private static string $current  = 'en';
    private static string $fallback = 'en';

    /** Load language file for the current user (called once in header). */
    public static function load(?string $code = null): void
    {
        // Determine language: param > session > DB user record > default
        if ($code) {
            self::$current = $code;
        } elseif (!empty($_SESSION['lang_code'])) {
            self::$current = $_SESSION['lang_code'];
        } else {
            self::$current = 'en';
        }

        self::$strings = self::readFile(self::$current);

        // Fallback to English for missing keys
        if (self::$current !== self::$fallback) {
            $fallback = self::readFile(self::$fallback);
            self::$strings = array_merge($fallback, self::$strings);
        }
    }

    private static function readFile(string $code): array
    {
        $path = dirname(__DIR__) . "/lang/{$code}/strings.php";
        if (file_exists($path)) {
            return require $path;
        }
        return [];
    }

    /** Translate a key with optional replacements. */
    public static function get(string $key, array $replace = []): string
    {
        $text = self::$strings[$key] ?? $key;
        foreach ($replace as $k => $v) {
            $text = str_replace(':' . $k, $v, $text);
        }
        return $text;
    }

    public static function setLang(string $code): void
    {
        $_SESSION['lang_code'] = $code;
        self::$current = $code;
        self::$strings = [];
        self::load($code);
    }

    public static function current(): string { return self::$current; }

    /** Return all available active languages from DB. */
    public static function available(): array
    {
        return Database::fetchAll('SELECT * FROM languages WHERE is_active=1 ORDER BY name');
    }

    /** Persist language choice for logged-in user. */
    public static function saveForUser(int $userId, string $code): void
    {
        Database::execute(
            'UPDATE users SET lang_code=? WHERE id=?',
            [$code, $userId]
        );
        self::setLang($code);
    }

    /** Is current language RTL (e.g. Arabic)? */
    public static function isRTL(): bool
    {
        $lang = Database::fetchOne(
            'SELECT rtl FROM languages WHERE code=?', [self::$current]
        );
        return (bool)($lang['rtl'] ?? false);
    }
}

/** Global helper function */
function __(string $key, array $replace = []): string
{
    return Lang::get($key, $replace);
}
