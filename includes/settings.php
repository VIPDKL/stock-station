<?php
defined('APP_RUN') or exit('No direct access');

class Setting
{
    private static $cache = null;

    public static function all()
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (DB::all("SELECT skey, svalue FROM " . PREFIX . "settings") as $r) {
                    self::$cache[$r['skey']] = $r['svalue'];
                }
            } catch (Throwable $ex) {
                self::$cache = [];
            }
        }
        return self::$cache;
    }

    public static function get($key, $default = null)
    {
        $a = self::all();
        return array_key_exists($key, $a) && $a[$key] !== '' ? $a[$key] : $default;
    }

    public static function set($key, $value)
    {
        DB::q(
            "INSERT INTO " . PREFIX . "settings (skey, svalue) VALUES (?,?)
             ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)",
            [$key, (string)$value]
        );
        self::$cache[$key] = (string)$value;
    }
}
