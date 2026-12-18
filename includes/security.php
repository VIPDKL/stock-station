<?php
defined('APP_RUN') or exit('No direct access');

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

function token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function verify_csrf()
{
    if (empty($_SESSION['csrf'])) {
        http_response_code(419);
        exit('会话已过期，请刷新页面后重试');
    }
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || $t === '' || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(419);
        exit('CSRF 校验失败，请返回刷新页面后重试');
    }
}

function flash($type, $msg)
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes()
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function client_ip()
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

function money($n, $dec = 2)
{
    return number_format((float)$n, $dec, '.', ',');
}

function pct($n)
{
    if ($n === null || $n === '') return '--';
    $v = (float)$n;
    return ($v >= 0 ? '+' : '') . number_format($v, 2) . '%';
}

function ts_to_date($ts)
{
    return $ts ? date('Y-m-d H:i', (int)$ts) : '—';
}

function is_post()
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input_post($k, $default = null)
{
    return isset($_POST[$k]) && $_POST[$k] !== '' ? trim((string)$_POST[$k]) : $default;
}

function safe_int($v, $min = 0, $max = PHP_INT_MAX)
{
    $v = (int)$v;
    return max($min, min($max, $v));
}

/** 保留系统/站点身份词，禁止普通用户注册为这些用户名 */
function reserved_usernames()
{
    return ['admin', 'administrator', 'root', 'null', 'system', 'official', 'support',
            'guest', '管理员', '官方', '客服', '站长', '系统', 'nullaccount', 'moderator'];
}

function is_reserved_username($name)
{
    $n = strtolower(trim((string)$name));
    foreach (reserved_usernames() as $r) {
        if ($n === $r) return true;
    }
    return false;
}

/** 当前用户偏好的资金显示单位：plain / wan / yi / k / m */
function current_money_unit()
{
    if (function_exists('Auth') && ($me = Auth::me()) && !empty($me['money_unit'])) {
        return (string)$me['money_unit'];
    }
    return (string)Setting::get('money_unit_default', 'plain');
}

/** 展示用资金格式化（计算仍用 money() 精确值） */
function fmt_money($n)
{
    $n = (float)$n;
    $u = current_money_unit();
    $sym = e(Setting::get('currency_symbol', '¥'));
    switch ($u) {
        case 'wan': return $sym . number_format($n / 10000, 2) . '万';
        case 'yi':  return $sym . number_format($n / 100000000, 2) . '亿';
        case 'k':   return number_format($n / 1000, 1) . 'K';
        case 'm':   return number_format($n / 1000000, 2) . 'M';
        default:    return $sym . money($n, 2);
    }
}

/** 解析 UA 得到浏览器与系统的粗略名称，用于系统日志 */
function parse_browser_ua($ua)
{
    $ua = (string)$ua;
    if ($ua === '') return ['browser' => '未知', 'os' => '未知'];
    $b = '其他';
    if (stripos($ua, 'Firefox') !== false) $b = 'Firefox';
    elseif (stripos($ua, 'Edg') !== false || stripos($ua, 'Edge') !== false) $b = 'Edge';
    elseif (stripos($ua, 'Chrome') !== false && stripos($ua, 'Chromium') !== false) $b = 'Chromium';
    elseif (stripos($ua, 'Chrome') !== false) $b = 'Chrome';
    elseif (stripos($ua, 'Safari') !== false) $b = 'Safari';
    elseif (stripos($ua, 'MicroMessenger') !== false) $b = '微信内置';
    $os = '未知';
    if (stripos($ua, 'Windows NT 10') !== false) $os = 'Windows 10/11';
    elseif (stripos($ua, 'Windows NT 6.3') !== false) $os = 'Windows 8.1';
    elseif (stripos($ua, 'Windows NT 6.1') !== false) $os = 'Windows 7';
    elseif (stripos($ua, 'Mac OS X') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS/iPadOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';
    return ['browser' => $b, 'os' => $os];
}

/** 写系统安全日志（不记录密码明文与完整令牌，只记哈希片段） */
function sys_log($event, $detail = '', $userId = null)
{
    try {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $pb = parse_browser_ua($ua);
        $tok = function_exists('session_id') && session_id() !== '' ? hash('sha256', session_id()) : '';
        DB::insert(
            "INSERT INTO " . PREFIX . "system_logs (user_id,username,event,detail,ip,ua,browser,os,token_hash,created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$userId, function_exists('Auth') && ($m = Auth::me()) ? $m['username'] : '',
             $event, mb_substr((string)$detail, 0, 1500), client_ip(), mb_substr($ua, 0, 250),
             $pb['browser'], $pb['os'], $tok !== '' ? substr($tok, 0, 64) : '', time()]
        );
    } catch (Throwable $ex) {
    }
}

/** 下单股数安全校验：100 整数倍、范围合理，绝不把超大数写进数据库造成 SQLSTATE 溢出 */
function validate_shares($v)
{
    if (!is_numeric($v)) return [null, '数量必须为数字'];
    $f = (float)$v;
    if ($f <= 0) return [null, '数量必须大于 0'];
    if ($f != floor($f)) return [null, '数量需为整数股'];
    $shares = (int)$f;
    if ($shares < 100 || $shares % 100 !== 0) return [null, '数量必须为 100 股的整数倍（最小 100 股）'];
    if ($shares > 2000000000) return [null, '单笔数量过大（上限 20 亿股），请减少数量'];
    return [$shares, ''];
}
