-- ============================================================
-- 云股行情 StockStation v2.1 数据库结构（安装器自动替换 __PREFIX__）
-- 字符集 utf8mb4 / InnoDB
-- 数值字段：股数 BIGINT，金额 DECIMAL(24,4)，避免 70 亿股等超大数量溢出报错
-- ============================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uid CHAR(16) NOT NULL DEFAULT '',
  username VARCHAR(32) NOT NULL,
  email VARCHAR(100) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  nickname VARCHAR(32) DEFAULT '',
  title VARCHAR(32) DEFAULT '新手股民',
  gender VARCHAR(8) NOT NULL DEFAULT 'secret',
  avatar VARCHAR(255) NOT NULL DEFAULT '',
  intro TEXT,
  show_email TINYINT NOT NULL DEFAULT 1,
  level TINYINT NOT NULL DEFAULT 1,
  role TINYINT NOT NULL DEFAULT 0,
  status TINYINT NOT NULL DEFAULT 1,
  cash DECIMAL(24,4) NOT NULL DEFAULT 1000000.0000,
  invite_code VARCHAR(16) DEFAULT NULL,
  invited_by INT NOT NULL DEFAULT 0,
  theme VARCHAR(8) NOT NULL DEFAULT 'light',
  money_unit VARCHAR(8) NOT NULL DEFAULT 'plain',
  hide_rank TINYINT NOT NULL DEFAULT 0,
  ban_reason VARCHAR(255) DEFAULT '',
  ban_until INT NOT NULL DEFAULT 0,
  ban_permanent TINYINT NOT NULL DEFAULT 0,
  failed_login INT NOT NULL DEFAULT 0,
  locked_until INT NOT NULL DEFAULT 0,
  last_login_at INT DEFAULT NULL,
  last_ip VARCHAR(45) DEFAULT NULL,
  last_ua VARCHAR(255) DEFAULT NULL,
  last_browser VARCHAR(60) DEFAULT NULL,
  last_os VARCHAR(60) DEFAULT NULL,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_username (username),
  UNIQUE KEY uk_uid (uid),
  UNIQUE KEY uk_invite (invite_code),
  KEY idx_email (email),
  KEY idx_rank (hide_rank, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__watchlist (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_user_code (user_id, code),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__holdings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  shares BIGINT UNSIGNED NOT NULL DEFAULT 0,
  avg_cost DECIMAL(24,4) NOT NULL DEFAULT 0,
  updated_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_user_code (user_id, code),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  side VARCHAR(8) NOT NULL,
  price DECIMAL(24,4) NOT NULL,
  shares BIGINT UNSIGNED NOT NULL,
  fee DECIMAL(24,4) NOT NULL DEFAULT 0,
  amount DECIMAL(24,4) NOT NULL,
  balance_after DECIMAL(24,4) NOT NULL,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__cashflows (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(16) NOT NULL,
  amount DECIMAL(24,4) NOT NULL,
  balance_after DECIMAL(24,4) NOT NULL,
  remark VARCHAR(160) DEFAULT '',
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__announcements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(120) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  body_format VARCHAR(8) NOT NULL DEFAULT 'md',
  atype VARCHAR(12) NOT NULL DEFAULT 'notice',
  width INT NOT NULL DEFAULT 0,
  height INT NOT NULL DEFAULT 0,
  ratio VARCHAR(12) NOT NULL DEFAULT '',
  pinned TINYINT NOT NULL DEFAULT 0,
  start_at INT NOT NULL DEFAULT 0,
  end_at INT NOT NULL DEFAULT 0,
  is_published TINYINT NOT NULL DEFAULT 1,
  created_at INT NOT NULL,
  updated_at INT NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__menus (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id INT NOT NULL DEFAULT 0,
  title VARCHAR(40) NOT NULL,
  url VARCHAR(120) NOT NULL,
  icon VARCHAR(20) DEFAULT '',
  roles VARCHAR(20) DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  visible TINYINT NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__settings (
  skey VARCHAR(40) NOT NULL,
  svalue TEXT,
  remark VARCHAR(120) DEFAULT '',
  PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- approve_status: approved 已批准 / pending 待审批 / rejected 已拒绝
-- applicant_id 为申请股民；owner_id 为获批后的实际拥有者
CREATE TABLE IF NOT EXISTS __PREFIX__stocks (
  code VARCHAR(20) NOT NULL,
  name VARCHAR(40) NOT NULL,
  market VARCHAR(6) NOT NULL DEFAULT 'a',
  seed TINYINT NOT NULL DEFAULT 1,
  source VARCHAR(8) NOT NULL DEFAULT 'api',
  owner_id INT UNSIGNED NOT NULL DEFAULT 0,
  applicant_id INT UNSIGNED NOT NULL DEFAULT 0,
  approve_status VARCHAR(10) NOT NULL DEFAULT 'approved',
  apply_reason VARCHAR(255) DEFAULT '',
  manual_price DECIMAL(24,4) NOT NULL DEFAULT 0,
  manual_pct DECIMAL(8,4) NOT NULL DEFAULT 0,
  trend VARCHAR(8) NOT NULL DEFAULT '',
  mode VARCHAR(10) NOT NULL DEFAULT 'flat',
  deposit DECIMAL(24,4) NOT NULL DEFAULT 0,
  approved_at INT NOT NULL DEFAULT 0,
  end_at INT NOT NULL DEFAULT 0,
  is_closed TINYINT NOT NULL DEFAULT 0,
  settled TINYINT NOT NULL DEFAULT 0,
  history_price DECIMAL(24,4) NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  is_deleted TINYINT NOT NULL DEFAULT 0,
  deleted_at INT NOT NULL DEFAULT 0,
  updated_at INT NOT NULL DEFAULT 0,
  PRIMARY KEY (code),
  KEY idx_market (market),
  KEY idx_owner (owner_id),
  KEY idx_apply (approve_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__charts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  pos INT NOT NULL DEFAULT 0,
  cols TINYINT NOT NULL DEFAULT 2,
  height INT NOT NULL DEFAULT 300,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_user_pos (user_id, pos),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- deletable: 1 用户可自行删除 0 不可删除
-- ephemeral: 1 阅读后即删除；expires_at: 到期时间戳(0=永不过期)；is_deleted: 软删除
CREATE TABLE IF NOT EXISTS __PREFIX__messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_id INT UNSIGNED NOT NULL DEFAULT 0,
  to_id INT UNSIGNED NOT NULL DEFAULT 0,
  type VARCHAR(12) NOT NULL DEFAULT 'mail',
  title VARCHAR(120) NOT NULL,
  body MEDIUMTEXT,
  body_format VARCHAR(8) NOT NULL DEFAULT 'md',
  amount DECIMAL(24,4) NOT NULL DEFAULT 0,
  is_read TINYINT NOT NULL DEFAULT 0,
  deletable TINYINT NOT NULL DEFAULT 1,
  ephemeral TINYINT NOT NULL DEFAULT 0,
  expires_at INT NOT NULL DEFAULT 0,
  is_deleted TINYINT NOT NULL DEFAULT 0,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_to (to_id),
  KEY idx_type (type),
  KEY idx_expire (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__invites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(16) NOT NULL,
  owner_id INT UNSIGNED NOT NULL,
  reward DECIMAL(24,4) NOT NULL DEFAULT 0,
  used_by INT UNSIGNED NOT NULL DEFAULT 0,
  used_at INT NOT NULL DEFAULT 0,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_code (code),
  KEY idx_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 操作日志（用户主动动作：买入/卖出/改密码/操盘等）
CREATE TABLE IF NOT EXISTS __PREFIX__logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  username VARCHAR(32) DEFAULT '',
  action VARCHAR(40) NOT NULL,
  detail VARCHAR(255) DEFAULT '',
  ip VARCHAR(45) DEFAULT '',
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 系统日志（认证与安全：注册、登录成功/失败、令牌、UA、浏览器、系统、时间段）
CREATE TABLE IF NOT EXISTS __PREFIX__system_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  username VARCHAR(32) DEFAULT '',
  event VARCHAR(24) NOT NULL,
  detail TEXT,
  ip VARCHAR(45) DEFAULT '',
  ua VARCHAR(255) DEFAULT '',
  browser VARCHAR(60) DEFAULT '',
  os VARCHAR(60) DEFAULT '',
  token_hash CHAR(64) DEFAULT '',
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_event (event),
  KEY idx_time (created_at),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 社区交流 / 个股评论：code='' 全局；parent_id=0 主帖，>0 回复某条；topic_id=0 未归类
CREATE TABLE IF NOT EXISTS __PREFIX__comments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL DEFAULT '',
  topic_id INT UNSIGNED NOT NULL DEFAULT 0,
  parent_id INT UNSIGNED NOT NULL DEFAULT 0,
  content TEXT NOT NULL,
  like_count INT NOT NULL DEFAULT 0,
  dislike_count INT NOT NULL DEFAULT 0,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  KEY idx_code (code),
  KEY idx_topic (topic_id),
  KEY idx_parent (parent_id),
  KEY idx_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 板块话题（管理员创建的聊天分区）
CREATE TABLE IF NOT EXISTS __PREFIX__comment_topics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(40) NOT NULL,
  description VARCHAR(255) DEFAULT '',
  code VARCHAR(20) NOT NULL DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  is_published TINYINT NOT NULL DEFAULT 1,
  created_at INT NOT NULL,
  updated_at INT NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 点赞 / 倒赞记录（同一用户对同一评论仅一票，防重复）
CREATE TABLE IF NOT EXISTS __PREFIX__comment_votes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  comment_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  vote TINYINT NOT NULL,
  created_at INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_user_comment (user_id, comment_id),
  KEY idx_comment (comment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------- 站点设置种子 ----------------
INSERT INTO __PREFIX__settings (skey, svalue, remark) VALUES
('site_name','云股行情','站点名称'),
('site_slogan','专业行情 · 模拟交易','站点副标题'),
('site_icon','default','安装时选择的内置图标 default/blue/green/warm'),
('initial_cash','1000000','新用户模拟初始资金（可填很大数字）'),
('register_gift','0','注册额外赠送资金（叠加初始资金）'),
('commission_rate','0.0003','买入佣金费率'),
('stamp_rate','0.001','卖出印花税率'),
('min_fee','5','单笔最低佣金(元)'),
('cache_ttl','10','行情缓存秒数'),
('reg_enabled','1','是否开放自助注册 1开0关'),
('invite_enabled','1','是否启用邀请码'),
('invite_reward','5000','邀请人奖励金额'),
('invitee_gift','1000','被邀请人额外赠送'),
('currency_symbol','¥','资金单位符号'),
('currency_rate','1','资金单位换算倍率（1=元）'),
('sync_enabled','1','是否同步外部行情 1开0关'),
('trade_limit_1','300000','1级用户单笔交易金额上限'),
('trade_limit_2','1000000','2级用户单笔交易金额上限'),
('trade_limit_3','2000000','3级用户单笔交易金额上限'),
('trade_limit_4','5000000','4级用户单笔交易金额上限'),
('trade_limit_5','10000000','5级用户单笔交易金额上限'),
('trade_limit_6','50000000','6级用户单笔交易金额上限'),
('chart_max','100','单用户多图表上限'),
('theme_default','light','默认主题 light/dark'),
('money_unit_default','plain','默认资金显示单位 plain/wan/yi/k/m'),
('fee_account','null','手续费归集账户用户名'),
('rank_hide_admin','1','管理员默认不进入排行榜 1是0否'),
('msg_deletable_default','1','后台发出的消息默认可删除'),
('msg_expire_days','30','消息到期自动删除天数 0=永不过期'),
('footer_text','本系统仅提供行情展示与模拟交易，不构成任何投资建议，不提供真实证券交易服务。','页脚声明'),
('footer_extra','TG@RSINB666','页脚联系方式'),
('tutorial_enabled','1','新用户是否自动发送新手教程邮件'),
('sponsor_name','','赞助商名称（留空不显示）'),
('sponsor_url','','赞助商链接'),
('ad_banner','','首页赞助/广告位纯文本（支持一行，留空不显示）'),
('friend_links','','友情链接，每行一条：名称|网址'),
('create_fee','10000000','创建一只自建股票需缴纳的费用（元，批准时从拥有者现金扣除）'),
('stock_deposit','1000000','自建股票托管保证金（元，批准时冻结，结市结算后退还/结转）'),
('trade_min_deposit','10000','普通用户可下单的最低现金保证金（元）'),
('min_lifetime_days','30','自建股票最短存续天数，结束时间不得早于批准后该天数')
ON DUPLICATE KEY UPDATE remark=VALUES(remark);

-- ---------------- 后台菜单种子 ----------------
INSERT INTO __PREFIX__menus (parent_id,title,url,icon,roles,sort,visible) VALUES
(0,'用户管理','admin/users.php','user','1,2',10,1),
(0,'消息与奖励','admin/mail.php','mail','1,2',15,1),
(0,'股票与行情','admin/stocks.php','chart','1,2',18,1),
(0,'公告管理','admin/announcements.php','bell','1,2',20,1),
(0,'交流话题','admin/topics.php','discuss','1,2',21,1),
(0,'站点设置','admin/settings.php','gear','1,2',30,1),
(0,'数据库维护','admin/database.php','db','1,2',35,1),
(0,'菜单管理','admin/menus.php','menu','1,2',40,1),
(0,'操作日志','admin/logs.php','log','1,2',50,1),
(0,'系统日志','admin/system_logs.php','syslog','1,2',52,1),
(0,'开发者工具','admin/dev.php','code','1,2',60,1),
(0,'PHP信息','admin/phpinfo.php','info','2',70,1);

-- ---------------- 公告种子 ----------------
INSERT INTO __PREFIX__announcements (title,body,body_format,atype,width,height,ratio,pinned,start_at,end_at,is_published,created_at,updated_at) VALUES
('欢迎使用云股行情模拟平台','## 欢迎\n\n- 实时行情 / 历史K线 / 多图表工作台\n- 虚拟资金模拟买卖、排行榜\n- 注册后可在「消息中心」查看新手教程\n\n> 所有交易均为虚拟资金，行情来自公共接口，可能存在延迟。','md','banner',0,0,'',1,0,0,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- ---------------- 热门股票种子（本地搜索兜底，实时价格由API获取） ----------------
INSERT INTO __PREFIX__stocks (code,name,market,seed,updated_at) VALUES
('sh600000','浦发银行','sh',1,0),
('sh600036','招商银行','sh',1,0),
('sh600519','贵州茅台','sh',1,0),
('sh601318','中国平安','sh',1,0),
('sh600900','长江电力','sh',1,0),
('sh601899','紫金矿业','sh',1,0),
('sh600276','恒瑞医药','sh',1,0),
('sh601012','隆基绿能','sh',1,0),
('sh600030','中信证券','sh',1,0),
('sh601398','工商银行','sh',1,0),
('sh601288','农业银行','sh',1,0),
('sh601988','中国银行','sh',1,0),
('sh600028','中国石化','sh',1,0),
('sh601857','中国石油','sh',1,0),
('sh600887','伊利股份','sh',1,0),
('sh601088','中国神华','sh',1,0),
('sh600309','万华化学','sh',1,0),
('sh601888','中国中免','sh',1,0),
('sh600031','三一重工','sh',1,0),
('sh603259','药明康德','sh',1,0),
('sh600941','中国移动','sh',1,0),
('sh601728','中国电信','sh',1,0),
('sh600104','上汽集团','sh',1,0),
('sh601668','中国建筑','sh',1,0),
('sh600048','保利发展','sh',1,0),
('sh601688','华泰证券','sh',1,0),
('sh600585','海螺水泥','sh',1,0),
('sh603501','韦尔股份','sh',1,0),
('sh688981','中芯国际','sh',1,0),
('sh601138','工业富联','sh',1,0),
('sz000001','平安银行','sz',1,0),
('sz000002','万科A','sz',1,0),
('sz000333','美的集团','sz',1,0),
('sz000651','格力电器','sz',1,0),
('sz000858','五粮液','sz',1,0),
('sz002594','比亚迪','sz',1,0),
('sz000725','京东方A','sz',1,0),
('sz002415','海康威视','sz',1,0),
('sz300750','宁德时代','sz',1,0),
('sz300059','东方财富','sz',1,0),
('sz002475','立讯精密','sz',1,0),
('sz000063','中兴通讯','sz',1,0),
('sz002230','科大讯飞','sz',1,0),
('sz300760','迈瑞医疗','sz',1,0),
('sz002352','顺丰控股','sz',1,0),
('sz000568','泸州老窖','sz',1,0),
('sz002714','牧原股份','sz',1,0),
('sz002027','分众传媒','sz',1,0),
('sz300015','爱尔眼科','sz',1,0),
('sz002241','歌尔股份','sz',1,0),
('sz000338','潍柴动力','sz',1,0),
('sz002460','赣锋锂业','sz',1,0),
('sz300124','汇川技术','sz',1,0),
('sz002304','洋河股份','sz',1,0),
('sz000776','广发证券','sz',1,0),
('sz002142','宁波银行','sz',1,0),
('sz300274','阳光电源','sz',1,0),
('sz002179','中航光电','sz',1,0),
('sz000538','云南白药','sz',1,0),
('sz002236','大华股份','sz',1,0)
ON DUPLICATE KEY UPDATE name=VALUES(name), market=VALUES(market);

INSERT INTO __PREFIX__stocks (code,name,market,seed,source,updated_at) VALUES
('hk00700','腾讯控股','hk',1,'api',0),
('hk09988','阿里巴巴-W','hk',1,'api',0),
('hk03690','美团-W','hk',1,'api',0),
('hk01810','小米集团-W','hk',1,'api',0),
('usAAPL','苹果','us',1,'api',0),
('usMSFT','微软','us',1,'api',0),
('usNVDA','英伟达','us',1,'api',0),
('usGOOGL','谷歌-A','us',1,'api',0),
('usTSLA','特斯拉','us',1,'api',0),
('usMETA','Meta','us',1,'api',0),
('usAMZN','亚马逊','us',1,'api',0),
('fxUSDCNY','美元/人民币','fx',1,'api',0),
('fxEURUSD','欧元/美元','fx',1,'api',0),
('fxUSDJPY','美元/日元','fx',1,'api',0),
('fxXAUUSD','伦敦金','fx',1,'api',0),
('ds0001','DeepSeek概念','ds',1,'custom',0)
ON DUPLICATE KEY UPDATE name=VALUES(name), market=VALUES(market);
