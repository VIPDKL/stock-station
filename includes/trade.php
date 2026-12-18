<?php
defined('APP_RUN') or exit('No direct access');

/** 模拟交易核心：事务 + 行锁，保证多用户并发下单资金一致 */
class Trade
{
    public static function quote($code)
    {
        $q = Market::quote($code);
        if (!$q || $q['price'] <= 0) return [null, '实时行情不可用，暂不能下单，请稍后重试'];
        return [$q, ''];
    }

    public static function buy($uid, $code, $shares)
    {
        list($q, $err) = self::quote($code);
        if ($err) return [false, $err];
        list($shares, $err) = validate_shares($shares);
        if ($err) return [false, $err];
        $row = Market::stockRow($code);
        if (!$row) return [false, '该品种不存在或已下架，无法买入'];
        if (($row['approve_status'] ?? 'approved') !== 'approved') {
            return [false, '该股票尚未通过管理员审批，暂不可交易'];
        }
        if ((int)($row['owner_id'] ?? 0) === $uid) {
            return [false, '不能买入自己创建 / 拥有的股票（仅可由他人交易）'];
        }
        if ((int)($row['is_closed'] ?? 0) === 1) {
            return [false, '该股票已结束交易，当前不可买入'];
        }
        $price = (float)$q['price'];
        if ($price <= 0) return [false, '当前价格异常，暂不能买入'];
        $gross = $price * $shares;
        if (!is_finite($gross) || $gross <= 0 || $gross > 1e18) return [false, '委托金额超出合理范围，请减少数量'];
        $comm  = max($gross * (float)Setting::get('commission_rate', '0.0003'), (float)Setting::get('min_fee', '5'));
        $total = $gross + $comm;
        DB::begin();
        try {
            $u = DB::row("SELECT cash, level FROM " . PREFIX . "users WHERE id=? FOR UPDATE", [$uid]);
            $minDeposit = (float)Setting::get('trade_min_deposit', '10000');
            if ((float)$u['cash'] < $minDeposit) throw new RuntimeException('账户可用资金低于交易保证金下限 ' . fmt_money($minDeposit) . ' 元，暂不能下单');
            $limit = Level::tradeLimit((int)$u['level']);
            if ($gross > $limit) throw new RuntimeException('超出当前等级单笔交易限额 ' . fmt_money($limit) . ' 元，请降低数量或联系管理员提升等级');
            if ((float)$u['cash'] < $total) throw new RuntimeException('可用资金不足，本次需支付约 ' . fmt_money($total) . ' 元');
            DB::q("UPDATE " . PREFIX . "users SET cash=cash-? WHERE id=?", [$total, $uid]);
            $h = DB::row("SELECT * FROM " . PREFIX . "holdings WHERE user_id=? AND code=?", [$uid, $code]);
            if ($h) {
                $ns = (int)$h['shares'] + $shares;
                $na = ((float)$h['shares'] * (float)$h['avg_cost'] + $gross) / $ns;
                DB::q("UPDATE " . PREFIX . "holdings SET shares=?, avg_cost=?, updated_at=? WHERE id=?",
                    [$ns, $na, time(), $h['id']]);
            } else {
                DB::insert("INSERT INTO " . PREFIX . "holdings (user_id,code,shares,avg_cost,updated_at) VALUES (?,?,?,?,?)",
                    [$uid, $code, $shares, $price, time()]);
            }
            $cashAfter = (float)$u['cash'] - $total;
            DB::insert("INSERT INTO " . PREFIX . "orders (user_id,code,side,price,shares,fee,amount,balance_after,created_at)
                VALUES (?,?,?,?,?,?,?,?,?)", [$uid, $code, 'buy', $price, $shares, $comm, $gross, $cashAfter, time()]);
            DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                VALUES (?,?,?,?,?,?)", [$uid, 'buy', -$total, $cashAfter, '买入 ' . $code . ' ' . $shares . '股', time()]);
            self::creditFee($comm, '买入佣金 ' . $code);
            DB::commit();
            return [true, '买入成交：' . $shares . '股 @ ' . money($price) . '，佣金 ' . money($comm) . ' 元'];
        } catch (Throwable $e) {
            DB::rollback();
            return [false, $e->getMessage()];
        }
    }

    public static function sell($uid, $code, $shares)
    {
        list($q, $err) = self::quote($code);
        if ($err) return [false, $err];
        list($shares, $err) = validate_shares($shares);
        if ($err) return [false, $err];
        $row = Market::stockRow($code);
        if (!$row) return [false, '该品种不存在或已下架，无法卖出'];
        if (($row['approve_status'] ?? 'approved') !== 'approved') {
            return [false, '该股票尚未通过审批，暂不可交易'];
        }
        if ((int)($row['owner_id'] ?? 0) === $uid) {
            return [false, '不能卖出自己创建 / 拥有的股票'];
        }
        if ((int)($row['is_closed'] ?? 0) === 1) {
            return [false, '该股票已结束交易，当前不可卖出'];
        }
        DB::begin();
        try {
            $h = DB::row("SELECT * FROM " . PREFIX . "holdings WHERE user_id=? AND code=? FOR UPDATE", [$uid, $code]);
            $holdQty = (float)($h['shares'] ?? 0);
            if (!$h || $holdQty < $shares) throw new RuntimeException('持仓不足，当前持有 ' . number_format($holdQty) . ' 股');
            $price = (float)$q['price'];
            if ($price <= 0) return [false, '当前价格异常，暂不能卖出'];
            $gross = $price * $shares;
            if (!is_finite($gross) || $gross <= 0 || $gross > 1e18) throw new RuntimeException('委托金额超出合理范围，请减少数量');
            $lu = DB::row("SELECT level FROM " . PREFIX . "users WHERE id=? FOR UPDATE", [$uid]);
            $limit = Level::tradeLimit((int)($lu['level'] ?? 1));
            if ($gross > $limit) throw new RuntimeException('超出当前等级单笔交易限额 ' . fmt_money($limit) . ' 元');
            $stamp = $gross * (float)Setting::get('stamp_rate', '0.001');
            $comm  = max($gross * (float)Setting::get('commission_rate', '0.0003'), (float)Setting::get('min_fee', '5'));
            $fee   = $stamp + $comm;
            $net   = $gross - $fee;
            $u = DB::row("SELECT cash FROM " . PREFIX . "users WHERE id=? FOR UPDATE", [$uid]);
            DB::q("UPDATE " . PREFIX . "users SET cash=cash+? WHERE id=?", [$net, $uid]);
            $left = $holdQty - $shares;
            if ($left <= 0) {
                DB::q("DELETE FROM " . PREFIX . "holdings WHERE id=?", [$h['id']]);
            } else {
                DB::q("UPDATE " . PREFIX . "holdings SET shares=?, updated_at=? WHERE id=?", [(string)$left, time(), $h['id']]);
            }
            $cashAfter = (float)$u['cash'] + $net;
            DB::insert("INSERT INTO " . PREFIX . "orders (user_id,code,side,price,shares,fee,amount,balance_after,created_at)
                VALUES (?,?,?,?,?,?,?,?,?)", [$uid, $code, 'sell', $price, $shares, $fee, $gross, $cashAfter, time()]);
            DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                VALUES (?,?,?,?,?,?)", [$uid, 'sell', $net, $cashAfter, '卖出 ' . $code . ' ' . $shares . '股（含印花税）', time()]);
            self::creditFee($fee, '卖出税费 ' . $code);
            DB::commit();
            return [true, '卖出成交：' . $shares . '股 @ ' . money($price) . '，税费合计 ' . money($fee) . ' 元'];
        } catch (Throwable $e) {
            DB::rollback();
            return [false, $e->getMessage()];
        }
    }

    /** 把手续费计入 null 超级账户（同一事务内执行） */
    public static function creditFee($amount, $remark = '')
    {
        $amount = (float)$amount;
        if ($amount <= 0) return;
        $acc = Setting::get('fee_account', 'null');
        $null = DB::row("SELECT id, cash FROM " . PREFIX . "users WHERE username = ?", [$acc]);
        if (!$null) return;
        DB::q("UPDATE " . PREFIX . "users SET cash = cash + ? WHERE id = ?", [$amount, $null['id']]);
        $bal = (float)$null['cash'] + $amount;
        DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
            VALUES (?,?,?,?,?,?)", [$null['id'], 'fee', $amount, $bal, mb_substr($remark, 0, 100), time()]);
    }

    /** 用户总资产（现金 + 实时市值） */
    public static function asset($uid)
    {
        $u = DB::row("SELECT cash FROM " . PREFIX . "users WHERE id=?", [$uid]);
        $rows = DB::all("SELECT code,shares,avg_cost FROM " . PREFIX . "holdings WHERE user_id=? AND shares>0", [$uid]);
        $codes = array_column($rows, 'code');
        $q = $codes ? Market::quotes($codes) : [];
        $mv = 0; $cost = 0;
        foreach ($rows as $r) {
            $p = $q[$r['code']]['price'] ?? (float)$r['avg_cost'];
            $mv += (float)$r['shares'] * $p;
            $cost += (float)$r['shares'] * (float)$r['avg_cost'];
        }
        return ['cash' => (float)$u['cash'], 'mv' => $mv, 'cost' => $cost, 'total' => (float)$u['cash'] + $mv];
    }
}
