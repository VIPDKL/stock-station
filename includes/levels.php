<?php
defined('APP_RUN') or exit('No direct access');

/**
 * 用户等级体系（1-6 级，仅管理员可调整）
 * 等级只影响前台能力，管理员 role>=1 不受等级限制。
 */
class Level
{
    const MAX = 6;

    public static function names()
    {
        return [
            1 => '1 级 · 普通股民',
            2 => '2 级 · 进阶股民',
            3 => '3 级 · 资深股民',
            4 => '4 级 · 专业操盘手',
            5 => '5 级 · 金牌操盘手',
            6 => '6 级 · 传奇操盘手',
        ];
    }

    public static function name($lv)
    {
        $n = self::names();
        $lv = max(1, min(self::MAX, (int)$lv));
        return isset($n[$lv]) ? $n[$lv] : $n[1];
    }

    /** 可创建的自定义股票数量 */
    public static function stockQuota($lv)
    {
        $map = [1 => 0, 2 => 1, 3 => 3, 4 => 6, 5 => 10, 6 => 20];
        $lv = max(1, min(self::MAX, (int)$lv));
        return $map[$lv];
    }

    /** 多图表工作台可创建的格数 */
    public static function chartQuota($lv)
    {
        $map = [1 => 3, 2 => 10, 3 => 20, 4 => 40, 5 => 60, 6 => 100];
        $lv = max(1, min(self::MAX, (int)$lv));
        $cap = (int)Setting::get('chart_max', '100');
        return min($cap, $map[$lv]);
    }

    /** 单笔交易金额上限（元） */
    public static function tradeLimit($lv)
    {
        $lv = max(1, min(self::MAX, (int)$lv));
        return (float)Setting::get('trade_limit_' . $lv, '1000000');
    }

    /** 是否允许对自己创建的股票手动操盘（微操盘） */
    public static function canOperate($lv)
    {
        return (int)$lv >= 2;
    }

    /** 是否允许创建自定义股票 */
    public static function canCreateStock($lv)
    {
        return self::stockQuota($lv) > 0;
    }
}
