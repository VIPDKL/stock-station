<?php
defined('APP_RUN') or exit('No direct access');

/**
 * 404 / 403 定制错误页
 * 风格：走失儿童救援中心（暖色调、寻亲求助渠道、回家按钮）
 * 说明：页面只展示公开权威求助渠道，不展示、不编造任何具体儿童信息。
 */
function error_page($code, $msg = '')
{
    http_response_code((int)$code);
    header('Content-Type: text/html; charset=utf-8');
    $base = defined('BASE_URL') ? BASE_URL : '/';
    $css = $base . 'public/css/style.css';
    $is403 = ((int)$code === 403);
    $title = $is403 ? '403 · 需要通行证' : '404 · 页面丢失了';
    $lead  = $is403
        ? '页面需要通行证才能进入。下方嵌入腾讯公益救助儿童内容，帮到需要帮助的孩子。'
        : '页面丢失了：它可能被移动、删除，或是链接输错了一个字。下方嵌入腾讯公益儿童救助页面，浏览之余也可以为困境儿童献出一份关注。';
    $detail = $msg !== '' ? '<p class="muted" style="margin:8px 0 0">' . e($msg) . '</p>' : '';
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="theme-color" content="#fff7ef">'
        . '<title>' . $title . '</title>'
        . '<link rel="icon" type="image/svg+xml" href="' . e($base . 'public/favicon.svg') . '">'
        . '<link rel="stylesheet" href="' . e($css) . '">'
        . '<style>'
        . 'body{background:#fff7ef;color:#2b2118;font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif;margin:0;padding:0}'
        . '.rescue-wrap{max-width:880px;margin:0 auto;padding:40px 18px 60px}'
        . '.rescue-badge{display:inline-flex;align-items:center;gap:8px;background:#ffe9d6;color:#b4530a;border-radius:999px;padding:7px 14px;font-size:13px;font-weight:600}'
        . '.rescue-card{background:#fff;border-radius:22px;padding:28px 24px;box-shadow:0 10px 34px rgba(180,83,10,.10);margin-top:18px}'
        . '.rescue-code{font-size:44px;font-weight:800;letter-spacing:-1px;color:#b4530a;margin:0}'
        . '.rescue-title{font-size:26px;font-weight:700;margin:10px 0 6px}'
        . '.rescue-lead{color:#6b5a4b;line-height:1.75;font-size:15px;margin:0}'
        . '.rescue-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:22px}'
        . '.rescue-item{background:#fffaf4;border:1px solid #f3e3d2;border-radius:16px;padding:14px 16px}'
        . '.rescue-item b{display:block;margin-bottom:6px;color:#8a4a12;font-size:14px}'
        . '.rescue-item span{font-size:13px;color:#6b5a4b;line-height:1.6}'
        . '.rescue-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:24px}'
        . '.rescue-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;text-decoration:none;font-weight:600;background:#b4530a;color:#fff}'
        . '.rescue-btn.ghost{background:#fff;color:#8a4a12;border:1px solid #ecd8c4}'
        . '.rescue-note{font-size:12.5px;color:#9a8574;margin-top:18px;line-height:1.7}'
        . '.rescue-iframe{width:100%;height:320px;border:0;border-radius:18px;background:#fff;margin-top:18px;box-shadow:inset 0 0 0 1px #f3e3d2}'
        . '.rescue-ext{display:inline-flex;margin-top:12px;font-size:13.5px;color:#b4530a;text-decoration:none;font-weight:600}'
        . '@media(max-width:700px){.rescue-grid{grid-template-columns:1fr}.rescue-code{font-size:34px}.rescue-title{font-size:21px}.rescue-iframe{height:260px}}'
        . '</style></head><body><div class="rescue-wrap">'
        . '<span class="rescue-badge">腾讯公益 · 儿童救助</span>'
        . '<div class="rescue-card">'
        . '<p class="rescue-code">' . (int)$code . '</p>'
        . '<h1 class="rescue-title">' . $title . '</h1>'
        . '<p class="rescue-lead">' . $lead . '</p>' . $detail
        . '<iframe class="rescue-iframe" src="https://gongyi.qq.com/" title="腾讯公益 · 救助儿童" loading="lazy" referrerpolicy="no-referrer" allowtransparency="true"></iframe>'
        . '<a class="rescue-ext" href="https://gongyi.qq.com/" target="_blank" rel="noopener">若上方嵌入未显示，点此直达腾讯公益·困境儿童救助 →</a>'
        . '<div class="rescue-grid">'
        . '<div class="rescue-item"><b>发现走失儿童请立即报警</b><span>拨打 110，说明时间、地点、孩子衣着与体貌特征，不要自行带走孩子。</span></div>'
        . '<div class="rescue-item"><b>公安部「团圆」系统</b><span>各地公安机关通过「团圆」系统即时发布失踪儿童信息，可向派出所报案录入。</span></div>'
        . '<div class="rescue-item"><b>宝贝回家公益寻亲</b><span>民间寻亲平台，可登记寻亲信息、查询已发布案例（宝贝回家官网可查）。</span></div>'
        . '</div>'
        . '<div class="rescue-actions">'
        . '<a class="rescue-btn" href="' . e($base) . 'index.php">回到首页</a>'
        . '<a class="rescue-btn ghost" href="' . e($base) . 'stock/list.php">去看行情</a>'
        . '<a class="rescue-btn ghost" href="' . e($base) . 'user/login.php">切换账号</a>'
        . '</div>'
        . '<p class="rescue-note">提示：本页仅为公益信息指引。若你正在寻找失踪的孩子，请优先联系当地公安机关或拨打 110；本站不收集、不展示任何个人与儿童信息。</p>'
        . '</div></div></body></html>';
    exit;
}
