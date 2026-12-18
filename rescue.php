<?php
define('APP_RUN', true);
require __DIR__ . '/includes/bootstrap.php';
$cur = Setting::get('currency_symbol', '¥');
page_head('走失儿童救援指引', '');
?>
<section class="card" style="padding:28px 26px 26px;background:linear-gradient(180deg,#fff8f0,#ffffff);border:1px solid #ffe3c9;border-radius:26px">
  <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div style="width:64px;height:64px;border-radius:20px;background:#ffefe0;display:flex;align-items:center;justify-content:center;font-size:30px">🧡</div>
    <div>
      <h1 style="margin:0 0 6px;font-size:24px">走失儿童救援指引</h1>
      <p class="muted" style="margin:0">本站不存储、不展示、不收集任何儿童个人信息。以下为公开、正规的求助渠道，供需要的人第一时间使用。</p>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:22px">
    <div class="card" style="padding:18px;border-radius:20px;background:#fff;border:1px solid #ffdfc2">
      <h3 style="margin:0 0 8px;font-size:16px">① 立即报警 110</h3>
      <p class="muted" style="margin:0 0 10px">儿童走失属于紧急警情。请第一时间拨打 <b>110</b>，说明走失时间、地点、衣着特征，并向属地派出所报案登记。</b></p>
      <p class="muted" style="margin:0;font-size:12px">黄金寻找时间为走失后的最初几小时，越早报警越好。</p>
    </div>
    <div class="card" style="padding:18px;border-radius:20px;background:#fff;border:1px solid #ffdfc2">
      <h3 style="margin:0 0 8px;font-size:16px">② 公安部“团圆”系统</h3>
      <p class="muted" style="margin:0 0 10px">公安部儿童失踪信息紧急发布平台（“团圆”系统），由公安机关统一发布权威寻人信息。</p>
      <p class="muted" style="margin:0;font-size:12px">请通过属地公安机关报案后，由警方录入发布；不要向任何非官方渠道提交儿童照片与身份信息。</p>
    </div>
    <div class="card" style="padding:18px;border-radius:20px;background:#fff;border:1px solid #ffdfc2">
      <h3 style="margin:0 0 8px;font-size:16px">③ “宝贝回家”公益寻亲</h3>
      <p class="muted" style="margin:0 0 10px">“宝贝回家”是长期从事寻亲公益的志愿者组织，可通过其官方网站登记寻亲信息、对接志愿者。</p>
      <p class="muted" style="margin:0;font-size:12px">请以官方网站公布的正规渠道为准，警惕任何索要费用的“寻人公司”。</p>
    </div>
  </div>

  <div class="card" style="margin-top:18px;padding:16px 18px;border-radius:18px;background:#fffdf8;border:1px solid #ffe9d6">
    <h3 style="margin:0 0 8px;font-size:15px">给家属的几条实用建议</h3>
    <ul style="margin:0;padding-left:20px;color:#5b6472;font-size:13.5px;line-height:1.9">
      <li>保持手机畅通，记住孩子近期清晰照片、身高、衣着、口音与明显体貌特征。</li>
      <li>走失地周边监控、公交/地铁站、医院、救助站是重点排查区域。</li>
      <li>不要同时在多个非官方平台公开孩子完整身份信息，避免被冒用。</li>
      <li>接到“已找到孩子、需要转账/验证”的电话，一律先向警方核实，谨防诈骗。</li>
    </ul>
  </div>

  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:20px">
    <a class="btn primary" href="<?= BASE_URL ?>index.php" style="border-radius:14px">返回首页</a>
    <a class="btn ghost" href="<?= BASE_URL ?>stock/list.php" style="border-radius:14px">去看行情</a>
  </div>
</section>
<?php page_foot(); ?>
