<?php
defined('APP_RUN') or exit('No direct access');

class Market
{
    /** 把用户输入统一为 sh600000 / hk00700 / usAAPL / fxUSDCNY / ds0001 / cXXXX 形式 */
    public static function code($raw)
    {
        $raw = trim((string)$raw);
        $raw = strtolower(preg_replace('/\s+/', '', $raw));
        if (preg_match('/^(sh|sz|bj)\d{6}$/', $raw)) return $raw;
        if (preg_match('/^hk\d{5}$/', $raw)) return $raw;
        if (preg_match('/^us[a-z]{1,6}$/', $raw)) return 'us' . strtoupper(substr($raw, 2));
        if (preg_match('/^fx[a-z0-9]{2,10}$/', $raw)) return 'fx' . strtoupper(substr($raw, 2));
        if (preg_match('/^ds\d{4}$/', $raw)) return $raw;
        if (preg_match('/^c[a-z0-9]{2,10}$/', $raw)) return $raw;
        if (preg_match('/^(\d{6})$/', $raw, $m)) {
            $n = $m[1];
            if (strpos($n, '6') === 0 || strpos($n, '9') === 0 || $n[0] === '5' || $n[0] === '1') return 'sh' . $n;
            if ($n[0] === '8' || $n[0] === '4') return 'bj' . $n;
            return 'sz' . $n;
        }
        return null;
    }

    /** 市场归类：a / hk / us / fx / ds / custom */
    public static function marketOf($code)
    {
        $c = strtolower((string)$code);
        if (preg_match('/^hk/', $c)) return 'hk';
        if (preg_match('/^us/', $c)) return 'us';
        if (preg_match('/^fx/', $c)) return 'fx';
        if (preg_match('/^ds/', $c)) return 'ds';
        if (preg_match('/^c[a-z0-9]/', $c)) return 'custom';
        return 'a';
    }

    public static function six($code)
    {
        return preg_replace('/^(sh|sz|bj)/', '', (string)$code);
    }

    private static function cachePath($key)
    {
        return DATA_DIR . '/cache/' . $key . '.cache';
    }

    /** 带文件缓存的 HTTP GET，先 curl 后 stream 回退 */
    public static function fetch($url, $ttl = 10)
    {
        $key = md5($url);
        $file = self::cachePath($key);
        if (is_dir(dirname($file)) && is_writable(dirname($file))) {
            if (is_file($file) && (time() - filemtime($file) < $ttl)) {
                return file_get_contents($file);
            }
        }
        $body = false;
        for ($try = 0; $try < 2; $try++) {
            if (function_exists('curl_init')) {
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    CURLOPT_ENCODING => '',
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                ]);
                $body = curl_exec($ch);
                curl_close($ch);
            }
            if ($body !== false && $body !== '') break;
            usleep(200000);
        }
        if ($body === false || $body === '') {
            $ctx = stream_context_create(['http' => [
                'timeout' => 8,
                'user_agent' => 'Mozilla/5.0',
            ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
            $body = @file_get_contents($url, false, $ctx);
        }
        if ($body !== false && $body !== '' && is_dir(dirname($file)) && is_writable(dirname($file))) {
            @file_put_contents($file, $body);
        }
        return $body === false ? null : $body;
    }

    /** 批量实时报价：手动/自定义股票走本地定价；其余走腾讯行情（可被后台停止同步） */
    public static function quotes(array $codes)
    {
        $codes = array_values(array_filter(array_unique($codes), [self::class, 'code']));
        if (!$codes) return [];
        $rows = self::stockRows($codes);
        $sync = Setting::get('sync_enabled', '1') === '1';
        $out = [];
        $apiCodes = [];
        foreach ($codes as $c) {
            $r = $rows[$c] ?? null;
            $isManual = !$sync
                || ($r && (($r['source'] ?? 'api') !== 'api'))
                || ($r && (float)($r['manual_price'] ?? 0) > 0 && !$sync);
            if ($isManual) {
                $out[$c] = self::manualQuote($c, $r);
            } else {
                $apiCodes[] = $c;
            }
        }
        if (!$apiCodes) return $out;

        $url = 'https://qt.gtimg.cn/q=' . implode(',', $apiCodes);
        $body = self::fetch($url, (int)Setting::get('cache_ttl', '10'));
        if ($body && !mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'GBK,GB18030');
        }
        if ($body && preg_match_all('/v_([a-z]{2}[A-Za-z0-9]+)="([^"]*)"/u', $body, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $f = explode('~', $m[2]);
                if (count($f) < 34 || !isset($f[3]) || $f[3] === '') continue;
                $code = self::code($m[1]);
                if (!$code) continue;
                $out[$code] = [
                    'code'     => $code,
                    'name'     => $f[1] ?? '',
                    'price'    => (float)$f[3],
                    'prev'     => (float)$f[4],
                    'open'     => (float)$f[5],
                    'vol'      => (float)($f[6] ?? 0),
                    'time'     => $f[30] ?? '',
                    'change'   => (float)($f[31] ?? 0),
                    'pct'      => (float)($f[32] ?? 0),
                    'high'     => (float)($f[33] ?? 0),
                    'low'      => (float)($f[34] ?? 0),
                    'amount'   => (float)($f[37] ?? 0),
                    'turnover' => $f[38] ?? '',
                    'pe'       => $f[39] ?? '',
                ];
            }
        }
        // 未取到报价的代码（含 hk/us/fx 上游缺失）用本地定价兜底，保证页面不空白
        foreach ($apiCodes as $c) {
            if (!isset($out[$c])) $out[$c] = self::manualQuote($c, $rows[$c] ?? null);
        }
        return $out;
    }

    /** 单只股票记录 */
    public static function stockRow($code)
    {
        try {
            return DB::row("SELECT * FROM " . PREFIX . "stocks WHERE code = ? AND is_deleted = 0", [$code]);
        } catch (Throwable $ex) {
            return null;
        }
    }

    /** 批量股票记录 code=>row */
    public static function stockRows(array $codes)
    {
        if (!$codes) return [];
        try {
            $in = implode(',', array_fill(0, count($codes), '?'));
            $rows = DB::all("SELECT * FROM " . PREFIX . "stocks WHERE code IN ($in)", $codes);
            $out = [];
            foreach ($rows as $r) $out[$r['code']] = $r;
            return $out;
        } catch (Throwable $ex) {
            return [];
        }
    }

    /** 稳定的基础价格（无手动价、且未同步时的兜底） */
    public static function basePrice($code)
    {
        $h = crc32(strtolower((string)$code));
        $price = 3 + ($h % 30000) / 100.0;
        if (strpos(strtolower($code), 'us') === 0) $price = 20 + ($h % 50000) / 100.0;
        if (strpos(strtolower($code), 'fx') === 0) {
            $map = ['fxusdcny' => 7.15, 'fxeurusd' => 1.08, 'fxusdjpy' => 150.2, 'fxxauusd' => 2380.0];
            $key = strtolower((string)$code);
            if (isset($map[$key])) return round($map[$key], 2);
            $price = 0.6 + ($h % 800) / 100.0;
        }
        if (strpos(strtolower($code), 'ds') === 0) $price = 8 + ($h % 2000) / 100.0;
        return round($price, 2);
    }

    /** 手动/自定义股票报价（后台操盘价优先） */
    public static function manualQuote($code, $row = null)
    {
        $name = $row['name'] ?? $code;
        $price = $row && (float)$row['manual_price'] > 0 ? (float)$row['manual_price'] : self::basePrice($code);
        $pct = $row ? (float)$row['manual_pct'] : 0;
        if ($pct == 0) {
            $trend = $row['trend'] ?? '';
            if ($trend === 'up') $pct = 3.20;
            elseif ($trend === 'down') $pct = -2.60;
            else $pct = 0.40;
            if ($row) {
                $h = crc32($code . date('Ymd'));
                $pct += (($h % 200) - 100) / 100.0 * 0.5;
            }
        }
        if ($pct <= -99) $pct = -99;
        $prev = $price / (1 + $pct / 100.0);
        $change = $price - $prev;
        return [
            'code'   => $code,
            'name'   => $name,
            'price'  => round($price, 2),
            'prev'   => round($prev, 2),
            'open'   => round($prev, 2),
            'high'   => round(max($price, $prev) * 1.006, 2),
            'low'    => round(min($price, $prev) * 0.994, 2),
            'change' => round($change, 2),
            'pct'    => round($pct, 2),
            'vol'    => 0,
            'amount' => 0,
            'time'   => date('Y-m-d H:i:s'),
            'turnover' => '',
            'pe'     => '',
            'manual' => true,
        ];
    }

    /** 合成 K 线：种子固定为 code+批准时间，历史一旦生成不随后续操盘改动；初始平盘，走势由 mode 驱动 */
    public static function syntheticKline($code, $n = 240)
    {
        $row = self::stockRow($code);
        // 固定种子：只依赖代码与批准时间（永不更新），保证历史序列可复现、不被后续操盘重放
        $seedBase = (int)($row['approved_at'] ?? 0);
        if ($seedBase <= 0) $seedBase = crc32(strtolower($code));
        mt_srand(crc32(strtolower($code) . '|' . $seedBase));

        $history = (float)($row['history_price'] ?? 0);
        $base = $history > 0 ? $history : self::basePrice($code); // 锁定的初始平盘价
        $mode = $row['mode'] ?? '';
        if (!$mode) {
            $trend = $row['trend'] ?? '';
            $mode = $trend === 'up' ? 'up' : ($trend === 'down' ? 'down' : 'flat');
        }
        $manual = $row && (float)$row['manual_price'] > 0 ? (float)$row['manual_price'] : 0;

        $days = [];
        $ts = time();
        while (count($days) < $n) {
            $d = date('Y-m-d', $ts);
            $w = (int)date('w', $ts);
            if ($w !== 0 && $w !== 6) $days[] = $d;
            $ts -= 86400;
        }
        $days = array_reverse($days);
        $count = count($days);

        $closes = [];
        $prev = $base;
        for ($i = 0; $i < $count; $i++) {
            $r = mt_rand(-1000, 1000) / 1000;
            switch ($mode) {
                case 'up':     $drift = 0.004 + $r * 0.002; break;   // 定向上涨
                case 'down':   $drift = -0.004 + $r * 0.002; break;  // 定向下跌
                case 'random': $drift = $r * 0.004; break;           // 每根随机上下
                case 'manual': $drift = $r * 0.0015; break;          // 手动操盘：窄幅围绕
                default:       $drift = $r * 0.002; break;           // 平盘震荡
            }
            $c = $prev * (1 + $drift);
            if ($c < 0.01) $c = 0.01;
            $prev = $c;
            $closes[] = round($c, 2);
        }
        // 当前（最后）一根跟随手动操盘价；历史各根保持种子序列不变
        if ($manual > 0) $closes[$count - 1] = round($manual, 2);

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $c = $closes[$i];
            // 第一根平盘：open=close=初始平盘价；其后 open 取前收
            $o = $i === 0 ? round($base, 2) : $closes[$i - 1];
            $hi = max($o, $c) * (1 + mt_rand(0, 100) / 10000);
            $lo = min($o, $c) * (1 - mt_rand(0, 100) / 10000);
            $vol = mt_rand(20000, 300000);
            $out[] = [$days[$i], round($o, 2), round($c, 2), round($hi, 2), round($lo, 2), $vol];
        }
        return $out;
    }

    public static function quote($code)
    {
        $q = self::quotes([$code]);
        return $q[$code] ?? null;
    }

    public static function indices()
    {
        return self::quotes(['sh000001', 'sz399001', 'sz399006', 'sh000300', 'sh000905']);
    }

    /** 东方财富涨/跌幅榜 */
    public static function hotList($dir = 'up', $n = 15)
    {
        $po = $dir === 'down' ? 0 : 1;
        $url = 'https://push2.eastmoney.com/api/qt/clist/get?pn=1&pz=' . (int)$n
            . '&po=' . $po . '&np=1&fltt=2&invt=2&fid=f3'
            . '&fs=m:0+t:6,m:0+t:80,m:1+t:2,m:1+t:23'
            . '&fields=f12,f14,f2,f3,f4,f5,f6,f15,f16,f17,f18';
        $body = self::fetch($url, 15);
        if (!$body) return ['error' => '行情源暂时不可用（网络受限），请稍后再试', 'list' => []];
        $j = $body ? json_decode($body, true) : null;
        $list = $j['data']['diff'] ?? null;
        $rows = [];
        if (is_array($list)) {
            foreach ($list as $r) {
                if (!isset($r['f12'])) continue;
                $rows[] = [
                    'code'   => self::code($r['f12']),
                    'name'   => $r['f14'] ?? '',
                    'price'  => (float)($r['f2'] ?? 0),
                    'pct'    => (float)($r['f3'] ?? 0),
                    'change' => (float)($r['f4'] ?? 0),
                    'vol'    => (float)($r['f5'] ?? 0),
                    'amount' => (float)($r['f6'] ?? 0),
                    'high'   => (float)($r['f15'] ?? 0),
                    'low'    => (float)($r['f16'] ?? 0),
                    'open'   => (float)($r['f17'] ?? 0),
                    'prev'   => (float)($r['f18'] ?? 0),
                ];
            }
        }
        // 远程榜不可用时，用本地种子股实时报价按涨跌幅排序兜底
        if (!$rows) {
            $seeds = self::seedStocks();
            $q = $seeds ? self::quotes(array_column($seeds, 'code')) : [];
            foreach ($q as $r) {
                if ($r['price'] <= 0) continue;
                $rows[] = [
                    'code' => $r['code'], 'name' => $r['name'], 'price' => $r['price'],
                    'pct' => $r['pct'], 'change' => $r['change'], 'vol' => $r['vol'],
                    'amount' => $r['amount'], 'high' => $r['high'], 'low' => $r['low'],
                    'open' => $r['open'], 'prev' => $r['prev'],
                ];
            }
            usort($rows, function ($a, $b) use ($dir) {
                return $dir === 'down' ? $a['pct'] <=> $b['pct'] : $b['pct'] <=> $a['pct'];
            });
            $rows = array_slice($rows, 0, $n);
            return ['error' => '远程涨跌幅榜接口暂不可用，已用本地股票实时行情兜底排序', 'list' => $rows];
        }
        return ['error' => null, 'list' => $rows];
    }

    /** 历史K线：日/周/月。手动/自定义/停止同步时用本地合成；否则多源回退 */
    public static function kline($code, $period = 'day', $n = 240)
    {
        $code = self::code($code);
        if (!$code) return ['error' => '代码格式无效', 'data' => []];
        $period = in_array($period, ['day', 'week', 'month'], true) ? $period : 'day';
        $row = self::stockRow($code);
        $sync = Setting::get('sync_enabled', '1') === '1';
        $manual = !$sync || ($row && (($row['source'] ?? 'api') !== 'api'));
        if ($manual) {
            $daily = self::syntheticKline($code, max((int)$n, 60));
            $data = $period === 'day' ? $daily : self::aggregateKline($daily, $period);
            return ['error' => null, 'period' => $period, 'data' => array_slice($data, -max(30, (int)$n)), 'source' => 'manual'];
        }
        $data = self::klineTencentProxy($code, $period, $n);
        if (!$data) $data = self::klineTencentOld($code, $period, $n);
        if (!$data) $data = self::klineSina($code, $period, $n);
        if (!$data) $data = self::klineEastmoney($code, $period, $n);
        if (!$data) {
            // 四源均不可用：退到本地合成，保证图表永远有内容
            $daily = self::syntheticKline($code, max((int)$n, 60));
            $data = $period === 'day' ? $daily : self::aggregateKline($daily, $period);
            return ['error' => '外部行情源暂不可达，已切换为本地模拟K线', 'period' => $period, 'data' => array_slice($data, -$n), 'source' => 'fallback'];
        }
        if (count($data) < 20) {
            // 部分海外品种外部接口只回极少量K线（如仅2根），改用本地确定性序列，避免图表异常
            $daily = self::syntheticKline($code, max((int)$n, 60));
            $data = $period === 'day' ? $daily : self::aggregateKline($daily, $period);
            return ['error' => null, 'period' => $period, 'data' => array_slice($data, -(int)$n), 'source' => 'fallback_short'];
        }
        $data = array_slice($data, -$n);
        return ['error' => null, 'period' => $period, 'data' => $data, 'source' => 'api'];
    }

    private static function klineTencentProxy($code, $period, $n)
    {
        $url = 'https://proxy.finance.qq.com/ifzqgtimg/appstock/app/newfqkline/get?param='
            . $code . ',' . $period . ',,,' . (int)$n . ',qfq';
        $body = self::fetch($url, 300);
        if (!$body) return [];
        $j = json_decode($body, true);
        $node = $j['data'][$code] ?? null;
        if (!is_array($node)) return [];
        $keys = ['qfq' . $period, $period, 'qfqday', 'day'];
        $src = [];
        foreach ($keys as $k) {
            if (!empty($node[$k]) && is_array($node[$k])) { $src = $node[$k]; break; }
        }
        return self::mapKlineRows($src);
    }

    /** 腾讯旧接口 web.ifzq.gtimg.cn（部分机房被 WAF 拦截） */
    private static function klineTencentOld($code, $period, $n)
    {
        $url = 'https://web.ifzq.gtimg.cn/appstock/app/fqkline/get?param='
            . $code . ',' . $period . ',,,' . (int)$n . ',qfq';
        $body = self::fetch($url, 300);
        if (!$body) return [];
        $j = json_decode($body, true);
        $node = $j['data'][$code] ?? null;
        if (!is_array($node)) return [];
        $src = $node['qfq' . $period] ?? ($node[$period] ?? []);
        return self::mapKlineRows($src);
    }

    /** 腾讯/东财通用的 [日期,开,收,高,低,量] 行映射 */
    private static function mapKlineRows(array $src)
    {
        $out = [];
        foreach ($src as $k) {
            if (!is_array($k) || count($k) < 6) continue;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$k[0])) continue;
            $out[] = [(string)$k[0], (float)$k[1], (float)$k[2], (float)$k[3], (float)$k[4], (float)$k[5]];
        }
        return $out;
    }

    /** 新浪财经日线（可作第三回退；周/月由日线聚合） */
    private static function klineSina($code, $period, $n)
    {
        $datalen = $period === 'day' ? min(1023, max(120, $n))
            : ($period === 'week' ? min(1023, $n * 5 + 20) : min(1023, $n * 22 + 40));
        $url = 'https://money.finance.sina.com.cn/quotes_service/api/json_v2.php/CN_MarketData.getKLineData?symbol='
            . $code . '&scale=240&ma=no&datalen=' . (int)$datalen;
        $body = self::fetch($url, 300);
        if (!$body) return [];
        $j = json_decode($body, true);
        if (!is_array($j)) return [];
        $daily = [];
        foreach ($j as $r) {
            if (!isset($r['day'], $r['open'], $r['close'], $r['high'], $r['low'])) continue;
            $daily[] = [
                (string)$r['day'], (float)$r['open'], (float)$r['close'],
                (float)$r['high'], (float)$r['low'], ((float)($r['volume'] ?? 0)) / 100, // 股→手
            ];
        }
        if (!$daily) return [];
        return $period === 'day' ? $daily : self::aggregateKline($daily, $period);
    }

    /** 东方财富 K 线（最后回退） */
    private static function klineEastmoney($code, $period, $n)
    {
        $six = self::six($code);
        $secid = ($six[0] === '6' || $six[0] === '9' || $six[0] === '5') ? '1.' . $six : '0.' . $six;
        if (strpos($code, 'bj') === 0) $secid = '0.' . $six;
        $klt = ['day' => 101, 'week' => 102, 'month' => 103][$period];
        $url = 'https://push2his.eastmoney.com/api/qt/stock/kline/get?secid=' . $secid
            . '&fields1=f1,f2,f3,f4,f5,f6&fields2=f51,f52,f53,f54,f55,f56,f57'
            . '&klt=' . $klt . '&fqt=1&beg=0&end=20500101&lmt=' . (int)$n;
        $body = self::fetch($url, 300);
        if (!$body) return [];
        $j = json_decode($body, true);
        $out = [];
        foreach (($j['data']['klines'] ?? []) as $line) {
            $p = explode(',', $line);
            if (count($p) < 6) continue;
            $out[] = [$p[0], (float)$p[1], (float)$p[2], (float)$p[3], (float)$p[4], (float)$p[5]];
        }
        return $out;
    }

    /** 把日线聚合为周线/月线：[日期,开,收,高,低,量] */
    private static function aggregateKline(array $daily, $period)
    {
        $out = [];
        $curKey = null;
        $cur = null;
        foreach ($daily as $k) {
            $ts = strtotime($k[0]);
            if ($ts === false) continue;
            $key = $period === 'week' ? date('Y-W', $ts) : date('Y-m', $ts);
            if ($key !== $curKey) {
                if ($cur !== null) $out[] = $cur;
                $cur = [$k[0], $k[1], $k[2], $k[3], $k[4], $k[5]];
                $curKey = $key;
            } else {
                $cur[2] = $k[2];                       // 收盘取区间最后一根
                $cur[3] = max($cur[3], $k[3]);         // 最高
                $cur[4] = min($cur[4], $k[4]);         // 最低
                $cur[5] += $k[5];                      // 成交量累加
            }
        }
        if ($cur !== null) $out[] = $cur;
        return $out;
    }

    /** 搜索建议：东方财富 + 本地种子库 */
    public static function suggest($q)
    {
        $q = trim($q);
        $out = [];
        if (mb_strlen($q) >= 1) {
            $url = 'https://searchapi.eastmoney.com/api/suggest/get?input=' . urlencode($q)
                . '&type=14&token=D43BF722C8E33BDC906FB84D85E326E8&count=10';
            $body = self::fetch($url, 60);
            if ($body) {
                $j = json_decode($body, true);
                $node = $j['QuotationCodeTable']['Data'] ?? ($j['data']['QuotationCodeTable']['Data'] ?? []);
                foreach ((array)$node as $r) {
                    $cls = $r['Classify'] ?? '';
                    if ($cls !== '' && $cls !== 'AStock') continue; // 剔除基金、债券、ETF等
                    $code = self::code($r['Code'] ?? '');
                    if ($code) $out[$code] = ['code' => $code, 'name' => $r['Name'] ?? ''];
                }
            }
        }
        try {
            $local = DB::all(
                "SELECT code, name FROM " . PREFIX . "stocks
                 WHERE code LIKE ? OR name LIKE ? LIMIT 10",
                ['%' . $q . '%', '%' . $q . '%']
            );
            foreach ($local as $r) {
                $out[$r['code']] = ['code' => $r['code'], 'name' => $r['name']]; // 本地种子优先
            }
        } catch (Throwable $ex) {
        }
        return array_values($out);
    }

    public static function seedStocks()
    {
        try {
            return DB::all("SELECT code, name, market FROM " . PREFIX . "stocks
                WHERE is_deleted = 0 AND approve_status = 'approved' ORDER BY code");
        } catch (Throwable $ex) {
            return [];
        }
    }

    /** 行情中心：按市场/关键词取股票（含自定义与概念） */
    public static function stockList($market = 'all', $keyword = '', $limit = 200)
    {
        $where = ['is_deleted = 0', "approve_status = 'approved'"];
        $args = [];
        if ($market !== '' && $market !== 'all') {
            if ($market === 'cn') $where[] = "market IN ('a','sh','sz','bj','')";
            else { $where[] = 'market = ?'; $args[] = $market; }
        }
        if ($keyword !== '') {
            $where[] = '(code LIKE ? OR name LIKE ?)';
            $args[] = '%' . $keyword . '%';
            $args[] = '%' . $keyword . '%';
        }
        try {
            return DB::all("SELECT * FROM " . PREFIX . "stocks WHERE " . implode(' AND ', $where)
                . " ORDER BY seed DESC, code ASC LIMIT " . (int)$limit, $args);
        } catch (Throwable $ex) {
            return [];
        }
    }
}
