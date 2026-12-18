<?php
defined('APP_RUN') or exit('No direct access');

class Auth
{
    public static function me()
    {
        if (empty($_SESSION['uid'])) return null;
        static $u = null;
        if ($u && $u['id'] == $_SESSION['uid']) return $u;
        $u = DB::row("SELECT * FROM " . PREFIX . "users WHERE id = ?", [$_SESSION['uid']]);
        return $u ?: null;
    }

    public static function hashPassword($plain)
    {
        return password_hash(hash('sha256', (string)$plain), PASSWORD_DEFAULT);
    }

    public static function verifyPassword($plain, $hash)
    {
        return password_verify(hash('sha256', (string)$plain), $hash);
    }

    public static function requireLogin()
    {
        if (!self::me()) {
            flash('warning', '请先登录');
            redirect(BASE_URL . 'user/login.php');
        }
        $b = self::blockReason(self::me());
        if ($b !== '') {
            self::logout();
            flash('danger', $b);
            redirect(BASE_URL . 'user/login.php');
        }
    }

    public static function requireAdmin()
    {
        self::requireLogin();
        if ((int)self::me()['role'] < 1) self::deny('需要管理员权限');
    }

    public static function requireDev()
    {
        self::requireLogin();
        if ((int)self::me()['role'] !== 2) self::deny('需要开发者权限');
    }

    public static function requireLevel($lv, $msg = '')
    {
        self::requireLogin();
        $u = self::me();
        if ((int)$u['role'] >= 1) return;
        if ((int)$u['level'] < (int)$lv) {
            self::deny($msg !== '' ? $msg : ('该功能需要 ' . (int)$lv . ' 级及以上股民权限，当前为 ' . (int)$u['level'] . ' 级'));
        }
    }

    public static function deny($msg)
    {
        if (!function_exists('error_page')) require_once __DIR__ . '/errorpage.php';
        error_page(403, $msg);
    }

    /** 账号是否可用；不可用时返回原因 */
    public static function blockReason($u)
    {
        $status = (int)$u['status'];
        if ($status === 1) return '';
        if ($status === 2) {
            $until = (int)$u['ban_until'];
            return '账号已被冻结：' . ($u['ban_reason'] ?: '违反站点规则')
                . ($until > 0 ? '（预计解冻 ' . date('Y-m-d H:i', $until) . '）' : '');
        }
        if ($status === 3) {
            if ((int)$u['ban_permanent'] === 1) {
                return '账号已被永久封禁：' . ($u['ban_reason'] ?: '违反站点规则');
            }
            $until = (int)$u['ban_until'];
            return '账号已被封禁：' . ($u['ban_reason'] ?: '违反站点规则')
                . ($until > 0 ? '（解封时间 ' . date('Y-m-d H:i', $until) . '）' : '');
        }
        return '账号已被禁用，请联系管理员';
    }

    public static function genInviteCode()
    {
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
            $exists = DB::row("SELECT id FROM " . PREFIX . "users WHERE invite_code = ?", [$code]);
        } while ($exists);
        return $code;
    }

    /** 16 位公开用户编号（数字+大写字母，全局唯一） */
    public static function genUid16()
    {
        do {
            $code = '';
            $pool = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
            for ($i = 0; $i < 16; $i++) $code .= $pool[random_int(0, strlen($pool) - 1)];
            $exists = DB::row("SELECT id FROM " . PREFIX . "users WHERE uid = ?", [$code]);
        } while ($exists);
        return $code;
    }

    /**
     * 注册：性别必填，邀请码可选
     * @return int|string 用户ID 或错误文案
     */
    public static function register($username, $password, $email = '', $gender = '', $inviteCode = '')
    {
        $username = trim($username);
        if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
            return '用户名需为2-20位中英文、数字或下划线';
        }
        if (strlen($password) < 6 || strlen($password) > 64) {
            return '密码长度需为6-64位';
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return '邮箱格式不正确';
        }
        $gender = in_array($gender, ['male', 'female', 'secret'], true) ? $gender : '';
        if ($gender === '') return '请选择性别（必填）';
        if (is_reserved_username($username)) {
            return '该名称为系统保留名称，不允许注册';
        }
        if (DB::row("SELECT id FROM " . PREFIX . "users WHERE username = ?", [$username])) {
            return '用户名已被注册';
        }
        if ($email && DB::row("SELECT id FROM " . PREFIX . "users WHERE email = ?", [$email])) {
            return '邮箱已被注册';
        }
        if (Setting::get('reg_enabled', '1') !== '1') {
            return '系统已关闭自助注册，请联系管理员开通账号';
        }

        $cash = (float)Setting::get('initial_cash', '1000000');
        $gift = (float)Setting::get('register_gift', '0');
        $cash += $gift;

        // 邀请码校验（可选）
        $inviter = null;
        $inviteCode = strtoupper(trim($inviteCode));
        if ($inviteCode !== '') {
            if (Setting::get('invite_enabled', '1') !== '1') {
                return '本站暂未开放邀请码';
            }
            $inviter = DB::row("SELECT * FROM " . PREFIX . "users WHERE invite_code = ?", [$inviteCode]);
            if (!$inviter) return '邀请码不存在，请核对后重填（也可留空）';
            if ((int)$inviter['status'] !== 1) return '该邀请码所属账号状态异常，暂不可用';
        }

        $code = self::genInviteCode();
        $uid16 = self::genUid16();
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $pb = parse_browser_ua($ua);
        $id = DB::insert(
            "INSERT INTO " . PREFIX . "users
            (uid, username, email, password_hash, nickname, title, gender, level, role, status, cash, invite_code, invited_by,
             last_ua, last_browser, last_os, created_at)
            VALUES (?,?,?,?,?,?,?,1,0,1,?,?,?,?,?,?,?)",
            [$uid16, $username, $email ?: null, self::hashPassword($password), $username, '新手股民', $gender,
             $cash, $code, $inviter ? (int)$inviter['id'] : 0, $ua, $pb['browser'], $pb['os'], time()]
        );
        sys_log('register', '注册账号 ' . $username . '，浏览器 ' . $pb['browser'] . ' / ' . $pb['os'], $id);
        DB::insert(
            "INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
             VALUES (?,?,?,?,?,?)",
            [$id, 'recharge', $cash, $cash, '开户赠送模拟资金' . ($gift > 0 ? '（含注册礼金）' : ''), time()]
        );

        // 新手教程站内信
        Mail::welcome($id);

        // 邀请奖励
        if ($inviter) {
            $reward = (float)Setting::get('invite_reward', '5000');
            $giftIn = (float)Setting::get('invitee_gift', '0');
            DB::insert("INSERT INTO " . PREFIX . "invites (code,owner_id,reward,used_by,used_at,created_at)
                        VALUES (?,?,?,?,?,?)",
                [$inviteCode, (int)$inviter['id'], $reward, $id, time(), time()]);
            if ($reward > 0) {
                DB::q("UPDATE " . PREFIX . "users SET cash = cash + ? WHERE id = ?", [$reward, $inviter['id']]);
                $bal = (float)DB::val("SELECT cash FROM " . PREFIX . "users WHERE id = ?", [$inviter['id']]);
                DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                             VALUES (?,?,?,?,?,?)",
                    [$inviter['id'], 'invite', $reward, $bal, '邀请新用户奖励', time()]);
                Mail::send($inviter['id'], '邀请奖励到账', "你邀请的 **{$username}** 已注册成功，奖励 **" . money($reward) . "** 已到账。", 'system', $reward);
            }
            if ($giftIn > 0) {
                DB::q("UPDATE " . PREFIX . "users SET cash = cash + ? WHERE id = ?", [$giftIn, $id]);
                $bal2 = (float)DB::val("SELECT cash FROM " . PREFIX . "users WHERE id = ?", [$id]);
                DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                             VALUES (?,?,?,?,?,?)",
                    [$id, 'invite_gift', $giftIn, $bal2, '邀请码新人礼金', time()]);
            }
        }
        return $id;
    }

    public static function attempt($username, $password)
    {
        $u = DB::row("SELECT * FROM " . PREFIX . "users WHERE username = ?", [trim($username)]);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $pb = parse_browser_ua($ua);
        if (!$u) {
            sys_log('login_fail', '账号不存在：' . trim($username), null);
            return '用户名不存在';
        }
        $block = self::blockReason($u);
        if ($block !== '') {
            sys_log('login_blocked', '登录被拒：' . $block, (int)$u['id']);
            return $block;
        }
        if ((int)$u['locked_until'] > time()) {
            sys_log('login_fail', '账号临时锁定：' . $u['username'], (int)$u['id']);
            return '账号已临时锁定，请 ' . date('H:i', (int)$u['locked_until']) . ' 后再试';
        }
        if (!self::verifyPassword($password, $u['password_hash'])) {
            DB::q("UPDATE " . PREFIX . "users SET failed_login = failed_login + 1 WHERE id = ?", [$u['id']]);
            $failN = (int)$u['failed_login'] + 1;
            sys_log('login_fail', '密码错误第 ' . $failN . ' 次，浏览器 ' . $pb['browser'] . ' / ' . $pb['os'], (int)$u['id']);
            if ($failN >= 5) {
                DB::q("UPDATE " . PREFIX . "users SET locked_until = ?, failed_login = 0 WHERE id = ?",
                    [time() + 900, $u['id']]);
                return '连续失败5次，账号已锁定15分钟';
            }
            return '密码错误，已失败 ' . $failN . ' 次';
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        DB::q("UPDATE " . PREFIX . "users
               SET failed_login=0, locked_until=0, last_login_at=?, last_ip=?, last_ua=?, last_browser=?, last_os=? WHERE id=?",
            [time(), client_ip(), $ua, $pb['browser'], $pb['os'], $u['id']]);
        sys_log('login_success', '登录成功，浏览器 ' . $pb['browser'] . ' / ' . $pb['os'], (int)$u['id']);
        self::log('login', '登录成功');
        return true;
    }

    public static function logout()
    {
        unset($_SESSION['uid']);
        session_regenerate_id(true);
    }

    public static function log($action, $detail = '')
    {
        $u = self::me();
        if (!$u) return;
        DB::insert(
            "INSERT INTO " . PREFIX . "logs (user_id,username,action,detail,ip,created_at)
             VALUES (?,?,?,?,?,?)",
            [$u['id'], $u['username'], $action, mb_substr($detail, 0, 240), client_ip(), time()]
        );
    }
}
