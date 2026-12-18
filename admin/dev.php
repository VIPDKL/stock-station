<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

$testCode = ''; $testPeriod = 'day'; $testResult = null;
if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    if ($act === 'cacheclear') {
        $n = 0;
        foreach (glob(DATA_DIR . '/cache/*.cache') ?: [] as $f) { @unlink($f); $n++; }
        flash('success', '已清理 ' . $n . ' 个缓存文件');
        redirect('dev.php');
    }
    if ($act === 'test') {
        $testCode = Market::code(input_post('code', ''));
        $testPeriod = in_array(input_post('period', 'day'), ['day', 'week', 'month']) ? input_post('period', 'day') : 'day';
        if (!$testCode) {
            $testResult = ['error' => '代码无效'];
        } else {
            $q = Market::quote($testCode);
            $k = Market::kline($testCode, $testPeriod, 120);
            $testResult = [
                'quote' => $q,
                'kline_error' => $k['error'],
                'kline_count' => count($k['data']),
                'kline_first' => $k['data'][0] ?? null,
                'kline_last'  => end($k['data']) ?: null,
            ];
        }
    }
}

$env = [];
$env[] = ['PHP 版本 >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION];
$env[] = ['pdo_mysql 扩展', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'OK' : '缺失'];
$env[] = ['curl 扩展', function_exists('curl_init'), function_exists('curl_init') ? 'OK' : '无curl（将用file_get_contents）'];
$env[] = ['allow_url_fopen', (bool)ini_get('allow_url_fopen'), ini_get('allow_url_fopen') ? 'On' : 'Off'];
$env[] = ['mbstring 扩展', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'OK' : '缺失'];
$env[] = ['json 扩展', extension_loaded('json'), extension_loaded('json') ? 'OK' : '缺失'];
$env[] = ['openssl 扩展', extension_loaded('openssl'), extension_loaded('openssl') ? 'OK' : '缺失'];
$env[] = ['data/cache 目录可写', is_writable(DATA_DIR . '/cache'), DATA_DIR . '/cache'];
$env[] = ['数据库连接正常', true, DB::pdo()->getAttribute(PDO::ATTR_SERVER_VERSION)];
$env[] = ['安装锁已存在（防重装）', is_file(DATA_DIR . '/installed.lock'), DATA_DIR . '/installed.lock'];

$cacheFiles = glob(DATA_DIR . '/cache/*.cache') ?: [];
$cacheSize = 0;
foreach ($cacheFiles as $f) $cacheSize += @filesize($f) ?: 0;

$endpoints = [
    ['GET', 'api/quote.php?codes=sh600519,sz300750', '批量实时报价（腾讯源）'],
    ['GET', 'api/index.php', '主要指数快照'],
    ['GET', 'api/hot.php?dir=up&n=15', '涨幅榜（东方财富源，dir=down为跌幅榜）'],
    ['GET', 'api/kline.php?code=sh600519&period=day&n=240', '历史K线：day/week/month，主源腾讯，回退东方财富'],
    ['GET', 'api/suggest.php?q=茅台', '股票搜索建议（东财+本地种子库）'],
    ['POST', 'trade/buy.php / trade/sell.php', '模拟下单（事务+行锁，100股整数倍）'],
];
admin_head('开发者工具', '60');
?>
<div class="grid c2">
  <div class="card">
    <h3>环境自检</h3>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>检测项</th><th>结果</th><th>详情</th></tr></thead>
      <tbody>
      <?php foreach ($env as $e): ?>
        <tr><td><?= e($e[0]) ?></td>
          <td><?= $e[1] ? '<span class="tag ok">通过</span>' : '<span class="tag bad">未通过</span>' ?></td>
          <td class="muted"><?= e(is_string($e[2]) ? $e[2] : ($e[1] ? 'OK' : 'FAIL')) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <h3>内置接口清单（服务端代理，对外不暴露上游Key）</h3>
    <div class="tbl-wrap"><table class="tbl">
      <thead><th>方法</th><th>路径</th><th>说明</th></thead>
      <tbody>
      <?php foreach ($endpoints as $ep): ?>
        <tr><td><?= e($ep[0]) ?></td><td><code><?= e($ep[1]) ?></code></td><td><?= e($ep[2]) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <h3 style="margin-top:16px">缓存状态</h3>
    <p class="muted">缓存文件 <?= count($cacheFiles) ?> 个，占用 <?= number_format($cacheSize / 1024, 1) ?> KB；TTL 可在站点设置调整。</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="action" value="cacheclear">
      <button class="btn dark" type="submit">清理全部缓存</button>
    </form>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <h3>行情接口连通性测试</h3>
  <form method="post" class="searchbar">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="action" value="test">
    <input name="code" value="<?= e($testCode ?: 'sh600519') ?>" placeholder="代码，如 sh600519 / 600519">
    <select name="period" style="width:auto">
      <option value="day" <?= $testPeriod === 'day' ? 'selected' : '' ?>>日K</option>
      <option value="week" <?= $testPeriod === 'week' ? 'selected' : '' ?>>周K</option>
      <option value="month" <?= $testPeriod === 'month' ? 'selected' : '' ?>>月K</option>
    </select>
    <button class="btn primary" type="submit">测试接口</button>
  </form>
  <?php if ($testResult !== null): ?>
    <pre style="background:#0f172a;color:#d1fae5;padding:14px;border-radius:8px;overflow:auto;font-size:12px"><?= e(json_encode($testResult, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) ?></pre>
  <?php endif; ?>
</div>
<?php admin_foot(); ?>
