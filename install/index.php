<?php
/**
 * 云股行情 Web 安装器
 * 支持：公共虚拟主机 / 面板自建数据库 / 二级域名 / 子目录部署
 * 数据库名不预设固定值，由用户填写；表前缀自定义；安装完成生成 includes/config.php
 */
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 1);

$dataDir  = dirname(__DIR__) . '/data';
$cacheDir = $dataDir . '/cache';
$lockFile = $dataDir . '/installed.lock';
$confFile = dirname(__DIR__) . '/includes/config.php';
$sqlFile  = __DIR__ . '/install.sql';

$locked = is_file($lockFile);

function check_ext($name) { return extension_loaded($name); }

$checks = [];
$checks[] = ['PHP 版本 >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>='), '当前 ' . PHP_VERSION];
$checks[] = ['pdo_mysql 扩展', check_ext('pdo_mysql'), check_ext('pdo_mysql') ? '已加载' : '未加载（需在虚拟主机面板开启）'];
$checks[] = ['curl 或 allow_url_fopen（行情接口拉取）', function_exists('curl_init') || ini_get('allow_url_fopen'),
    function_exists('curl_init') ? 'curl 可用' : (ini_get('allow_url_fopen') ? 'allow_url_fopen 可用' : '两者均不可用，行情将无法更新')];
$checks[] = ['mbstring 扩展', check_ext('mbstring'), check_ext('mbstring') ? '已加载' : '未加载'];
$checks[] = ['json 扩展', check_ext('json'), check_ext('json') ? '已加载' : '未加载'];
$checks[] = ['data 目录可写', is_dir($dataDir) && is_writable($dataDir), $dataDir];
$checks[] = ['includes 目录可写（写配置文件）', is_dir(dirname(__DIR__) . '/includes') && is_writable(dirname(__DIR__) . '/includes'), dirname(__DIR__) . '/includes'];
$checks[] = ['install.sql 可读', is_file($sqlFile) && is_readable($sqlFile), $sqlFile];
$allPass = true;
foreach ($checks as $c) if (!$c[1]) $allPass = false;

$step = $_GET['step'] ?? 'check';
$messages = [];

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    $host = trim($_POST['db_host'] ?? 'localhost');
    $port = (int)($_POST['db_port'] ?? 3306) ?: 3306;
    $dbname = trim($_POST['db_name'] ?? '');
    $dbuser = trim($_POST['db_user'] ?? '');
    $dbpass = (string)($_POST['db_pass'] ?? '');
    $prefix = preg_replace('/[^a-z0-9_]/', '', strtolower($_POST['db_prefix'] ?? 'stk_'));
    if ($prefix === '') $prefix = 'stk_';
    $siteName = trim($_POST['site_name'] ?? '云股行情');
    $adminUser = trim($_POST['admin_user'] ?? 'admin');
    $adminPass = $_POST['admin_pass'] ?? '';
    $useDefaultPass = ($adminPass === '');
    if ($useDefaultPass) $adminPass = 'admin123';

    if ($dbname === '' || $dbuser === '') {
        $messages[] = ['error', '数据库名与数据库用户名不能为空'];
    } elseif (!preg_match('/^[A-Za-z0-9_一-龥]{2,20}$/u', $adminUser)) {
        $messages[] = ['error', '管理员用户名需为2-20位字母、数字、下划线或中文'];
    } elseif (strlen($adminPass) < 6) {
        $messages[] = ['error', '管理员密码至少6位'];
    } elseif (!$allPass) {
        $messages[] = ['error', '环境检测存在未通过项，请先在虚拟主机面板开启对应扩展或修正目录权限'];
    } else {
        try {
            // 先尝试带库连接；失败再不带库连接并尝试建库
            try {
                $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            } catch (Throwable $e1) {
                $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $dbuser, $dbpass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                try { $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); } catch (Throwable $e2) {}
                $pdo->exec("USE `$dbname`");
            }

            $sql = str_replace('__PREFIX__', $prefix, file_get_contents($sqlFile));
            // 去掉注释行，按分号逐条执行
            $lines = preg_split('/\r\n|\r|\n/', $sql);
            $clean = [];
            foreach ($lines as $ln) {
                $trim = ltrim($ln);
                if (strpos($trim, '--') === 0) continue;
                $clean[] = $ln;
            }
            $body = implode("\n", $clean);
            $stmts = array_filter(array_map('trim', preg_split('/;\s*\n/', $body)));
            foreach ($stmts as $stmt) {
                if ($stmt === '') continue;
                $pdo->exec($stmt);
            }

            // 初始化管理员（已存在则跳过）；固定邀请码 RSINB666，语义 UID 尾号 0001
            $adminUid = str_pad('1', 16, '0', STR_PAD_LEFT);
            $exists = $pdo->prepare("SELECT id FROM `{$prefix}users` WHERE username=?");
            $exists->execute([$adminUser]);
            if (!$exists->fetchColumn()) {
                $ins = $pdo->prepare("INSERT INTO `{$prefix}users`
                    (uid,username,password_hash,nickname,title,gender,level,role,status,cash,invite_code,created_at)
                    VALUES (?,?,?,?,?,?,6,1,1,?,?,?)");
                $ins->execute([$adminUid, $adminUser, password_hash(hash('sha256', $adminPass), PASSWORD_DEFAULT),
                    $adminUser, '站长', 'secret', 1000000, 'RSINB666', time()]);
                $uid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO `{$prefix}cashflows`
                    (user_id,type,amount,balance_after,remark,created_at) VALUES (?,?,?,?,?,?)")
                    ->execute([$uid, 'recharge', 1000000, 1000000, '开户赠送模拟资金', time()]);
            }

            // 超级账户 null：手续费归集 + 管理权限，语义 UID 尾号 0000，1024 位超强密码（sha256 预处理 + password_hash 存储）
            $nullPwd = '';
            $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*-_=+';
            for ($i = 0; $i < 1024; $i++) $nullPwd .= $alpha[random_int(0, strlen($alpha) - 1)];
            $nullUid = str_pad('0', 16, '0', STR_PAD_LEFT);
            $exists->execute(['null']);
            if (!$exists->fetchColumn()) {
                $ins2 = $pdo->prepare("INSERT INTO `{$prefix}users`
                    (uid,username,password_hash,nickname,title,gender,level,role,status,cash,invite_code,created_at)
                    VALUES (?,?,?,?,?,?,6,1,1,0,?,?)");
                $ins2->execute([$nullUid, 'null', password_hash(hash('sha256', $nullPwd), PASSWORD_DEFAULT),
                    '手续费归集账户', '超级管理', 'secret', 'NULLACC', time()]);
            }
            @file_put_contents($dataDir . '/null_account.txt',
                "username: null\npassword(1024): {$nullPwd}\ncreated: " . date('c') . "\n");
            @chmod($dataDir . '/null_account.txt', 0600);

            // 新手教程邮件模板（to_id=0，新用户注册时自动复制一封）
            $tpl = $pdo->query("SELECT COUNT(*) FROM `{$prefix}messages` WHERE type='tutorial'")->fetchColumn();
            if (!$tpl) {
                $pdo->prepare("INSERT INTO `{$prefix}messages` (from_id,to_id,type,title,body,body_format,amount,is_read,created_at)
                    VALUES (0,0,'tutorial','新手教程：3 分钟玩转云股行情',?, 'md',0,0,?)")
                    ->execute([
"## 欢迎来到云股行情\n\n这是一份**新手教程**，读完你就能开始模拟炒股。\n\n### 一、基础流程\n1. **注册登录**：注册时请选择性别（必填），有邀请码可填在邀请码框。\n2. **看行情**：首页「市场概览」→「行情中心」可按市场（A股 / 港股 / 美股 / 外汇 / 概念）筛选。\n3. **看 K 线**：进入个股详情页，支持 **拖动平移、滚轮/双指缩放、副图指标（成交量 / MACD / KDJ / RSI）**，可切换日/周/月线。\n4. **模拟买入**：交易中心输入数量（100 股整数倍），点「确认买入」；卖出同理。\n5. **查看资产**：交易中心与排行榜可看总资产与收益率。\n\n### 二、多图表工作台\n- 在「我的 → 多图表」中，点「添加更多」，输入代码（如 `sh600519`、`hk00700`、`usAAPL`、`fxUSDCNY`）即可创建一格 K 线。\n- 支持 1–4 列布局、每格高度可拖动调整，单用户上限 100 格。\n\n### 三、等级与权限\n| 等级 | 能力 |\n|---|---|\n| 1 级 | 买卖、自选、3 格图表 |\n| 2 级 | 创建 1 只自定义股票、微操盘、10 格图表、更高限额 |\n| 3 级 | 创建 3 只股票、20 格图表 |\n| 4 级 | 创建 6 只、40 格 |\n| 5 级 | 创建 10 只、60 格 |\n| 6 级 | 创建 20 只、100 格（仍低于管理员） |\n\n等级只能由管理员在后台调整。\n\n### 四、站内信\n- 本页即「消息中心」，支持 **Markdown** 渲染。\n- 后台可发送系统提示、奖励/扣款通知。\n\n> 全部交易均为虚拟资金，不构成投资建议。祝交易愉快！",
                    time()
                ]);
            }

            // 站点图标选择：留空使用默认 favicon；可填 emoji 或图标 URL
            $siteIcon = trim((string)($_POST['site_icon'] ?? ''));
            $siteIcon = mb_substr($siteIcon, 0, 80);
            $ups = $pdo->prepare("INSERT INTO `{$prefix}settings` (skey,svalue,remark) VALUES ('site_icon',?,'站点图标 emoji 或 URL，空=默认')
                ON DUPLICATE KEY UPDATE svalue=VALUES(svalue)");
            $ups->execute([$siteIcon]);

            // 写配置文件
            $cfg = "<?php\n// 由安装器自动生成，请勿手工修改数据库凭据；如需重装先删除 data/installed.lock\n"
                . "define('DB_HOST', " . var_export($host, true) . ");\n"
                . "define('DB_PORT', " . (int)$port . ");\n"
                . "define('DB_NAME', " . var_export($dbname, true) . ");\n"
                . "define('DB_USER', " . var_export($dbuser, true) . ");\n"
                . "define('DB_PASS', " . var_export($dbpass, true) . ");\n"
                . "define('PREFIX', " . var_export($prefix, true) . ");\n"
                . "define('APP_KEY', " . var_export(bin2hex(random_bytes(16)), true) . ");\n"
                . "define('SITE_NAME', " . var_export($siteName, true) . ");\n";
            if (!@file_put_contents($confFile, $cfg)) {
                throw new RuntimeException('无法写入 includes/config.php，请检查目录权限');
            }
            @mkdir($cacheDir, 0755, true);
            @file_put_contents($lockFile, "installed at " . date('Y-m-d H:i:s') . "\n");
            $step = 'done';
            $messages[] = ['ok', '安装完成！数据库 ' . $dbname . '（表前缀 ' . $prefix . '）初始化成功。'];
        } catch (Throwable $e) {
            $messages[] = ['error', '安装失败：' . $e->getMessage() . '（若数据库由虚拟主机面板预创建，请确认库名、用户名、密码及用户授权正确）'];
            $step = 'form';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f1830">
<title>安装向导 - 云股行情</title>
<link rel="stylesheet" href="../public/css/style.css?v=<?= @filemtime(__DIR__ . '/../public/css/style.css') ?>">
</head>
<body class="install-body">
<div class="install-card">
  <h1>云股行情 · 安装向导</h1>
  <p class="muted" style="margin-bottom:14px">步骤：① 环境检测 → ② 数据库连接 → ③ 站点与管理员 → 完成。支持公共虚拟主机、二级域名与子目录部署。</p>
  <?php foreach ($messages as $m): ?>
    <div class="flash flash-<?= $m[0] === 'ok' ? 'success' : 'danger' ?>"><?= htmlspecialchars($m[1]) ?></div>
  <?php endforeach; ?>

  <?php if ($locked): ?>
    <div class="flash flash-warning">系统已安装完成。如需重装，请先删除 <code>data/installed.lock</code> 与 <code>includes/config.php</code> 后重新访问本页。</div>
    <a class="btn primary" href="../index.php">进入站点首页</a>
  <?php elseif ($step === 'check'): ?>
    <h3>① 环境检测</h3>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>检测项</th><th>结果</th><th>说明</th></tr></thead>
      <tbody>
      <?php foreach ($checks as $c): ?>
        <tr><td><?= htmlspecialchars($c[0]) ?></td>
          <td><?= $c[1] ? '<span class="tag ok">通过</span>' : '<span class="tag bad">未通过</span>' ?></td>
          <td class="muted"><?= htmlspecialchars($c[2]) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">说明：行情数据通过公共行情接口（腾讯 qt.gtimg.cn / web.ifzq.gtimg.cn、东方财富 push2.eastmoney.com）服务端代理获取，无需在本地申请API Key；服务器需能访问外网。</p>
    <?php if ($allPass): ?>
      <a class="btn primary" href="index.php?step=form">下一步：填写数据库与管理员信息</a>
    <?php else: ?>
      <div class="flash flash-danger">存在未通过项，请在虚拟主机/服务器面板处理后刷新本页。</div>
    <?php endif; ?>

  <?php elseif ($step === 'form'): ?>
    <h3>② 数据库连接（库名不固定，按虚拟主机分配填写）</h3>
    <form method="post" action="index.php?step=form">
      <input type="hidden" name="action" value="install">
      <div class="form-grid">
        <label>数据库主机<input name="db_host" value="localhost" required></label>
        <label>端口<input name="db_port" value="3306"></label>
        <label>数据库名（自行填写，无固定命名要求）<input name="db_name" placeholder="如 mystock_db" required></label>
        <label>数据库用户<input name="db_user" required></label>
        <label>数据库密码<input name="db_pass" type="password"></label>
        <label>表前缀<input name="db_prefix" value="stk_"></label>
      </div>
      <h3>③ 站点与管理员账号</h3>
      <div class="form-grid">
        <label>站点名称<input name="site_name" value="云股行情"></label>
        <label>管理员账号（建议不超过12位）<input name="admin_user" value="admin" maxlength="16"></label>
        <label>管理员密码（请自行设置强密码；完成页与登录页均不回显）<input name="admin_pass" type="password" minlength="6" placeholder="至少6位"></label>
        <label>站点图标（选填：emoji 如 📈，或 .svg/.png 网址；留空=默认图标）<input name="site_icon" placeholder="留空使用默认"></label>
      </div>
      <p class="muted" style="font-size:13px">管理员邀请码固定为 <code>RSINB666</code>；普通新用户注册后自动获得随机邀请码与 16 位 UID。</p>
      <button class="btn primary" type="submit">开始安装</button>
      <a class="btn ghost" href="index.php">返回环境检测</a>
    </form>

  <?php elseif ($step === 'done'): ?>
    <div class="flash flash-success">数据库初始化与管理员账号创建成功。</div>
    <h3>安装完成</h3>
    <div class="kv-list">
      <div><span>管理员账号</span><b><code><?= htmlspecialchars($adminUser ?? 'admin') ?></code></b></div>
      <div><span>管理员密码</span><b>请使用安装时填写的密码登录（页面不回显明文；登录后请立即在个人中心修改）</b></div>
      <div><span>管理员邀请码</span><b><code>RSINB666</code>（固定）</b></div>
      <div><span>手续费归集账户</span><b><code>null</code>（同时是管理账户，余额自动累加所有交易手续费）</b></div>
      <div><span>null 账户密码</span><b>共 1024 位，完整密码仅存于 <code>data/null_account.txt</code>，不在本页展示</b></div>
      <div><span>数据库名</span><b><code><?= htmlspecialchars($dbname ?? '') ?></code></b></div>
      <div><span>表前缀</span><b><code><?= htmlspecialchars($prefix ?? 'stk_') ?></code></b></div>
    </div>
    <div class="flash flash-warning" style="margin-top:16px">安全提示：<code>null</code> 账户的完整 1024 位密码已写入 <code>data/null_account.txt</code>（已设置为 0600 且 Web 不可访问），请立即下载保存后删除该文件；安装完成后建议删除或重命名 <code>/install</code> 目录。</div>
    <div class="qty-quick">
      <a class="btn primary" href="../index.php">前往首页</a>
      <a class="btn ghost" href="../user/login.php">前往登录</a>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
