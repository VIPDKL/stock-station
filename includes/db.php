<?php
defined('APP_RUN') or exit('No direct access');

class DB
{
    private static $pdo = null;

    public static function pdo()
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        if (!defined('DB_HOST')) {
            throw new RuntimeException('数据库配置缺失，请先运行安装程序');
        }
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : 3306)
            . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
        ];
        try {
            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            throw new RuntimeException('数据库连接失败：' . $e->getMessage());
        }
        return self::$pdo;
    }

    public static function q($sql, $params = [])
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function row($sql, $params = [])
    {
        $r = self::q($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function all($sql, $params = [])
    {
        return self::q($sql, $params)->fetchAll();
    }

    public static function col($sql, $params = [])
    {
        return self::q($sql, $params)->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    public static function val($sql, $params = [])
    {
        $st = self::q($sql, $params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function exec($sql, $params = [])
    {
        $st = self::q($sql, $params);
        return $st->rowCount();
    }

    public static function insert($sql, $params = [])
    {
        self::q($sql, $params);
        return (int)self::pdo()->lastInsertId();
    }

    public static function begin()
    {
        self::pdo()->beginTransaction();
    }
    public static function commit()
    {
        self::pdo()->commit();
    }
    public static function rollback()
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
    }
}
