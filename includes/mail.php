<?php
defined('APP_RUN') or exit('No direct access');

/**
 * 站内信 / 系统提示 / 奖励通知
 * body_format=md 时按轻量 Markdown 渲染（先转义再解析，防 XSS）
 */
class Mail
{
    public static function send($toId, $title, $body, $type = 'system', $amount = 0, $fromId = 0, $format = 'md', array $opts = [])
    {
        $deletable = isset($opts['deletable']) ? (int)$opts['deletable'] : (Setting::get('msg_deletable_default', '1') === '1' ? 1 : 0);
        $ephemeral = !empty($opts['ephemeral']) ? 1 : 0;
        $expiresAt = (int)($opts['expires_at'] ?? 0);
        if ($expiresAt === 0 && !$ephemeral) {
            $days = (int)Setting::get('msg_expire_days', '30');
            $expiresAt = $days > 0 ? time() + $days * 86400 : 0;
        }
        return DB::insert(
            "INSERT INTO " . PREFIX . "messages
             (from_id,to_id,type,title,body,body_format,amount,is_read,deletable,ephemeral,expires_at,is_deleted,created_at)
             VALUES (?,?,?,?,?,?,?,0,?,?,?,0,?)",
            [$fromId, $toId, $type, mb_substr($title, 0, 120), $body, $format, $amount, $deletable, $ephemeral, $expiresAt, time()]
        );
    }

    /** 清理：到期消息软删除；返回条数（不触碰余额与订单） */
    public static function collect()
    {
        try {
            return DB::exec(
                "UPDATE " . PREFIX . "messages SET is_deleted = 1 WHERE expires_at > 0 AND expires_at < ? AND is_deleted = 0",
                [time()]
            );
        } catch (Throwable $ex) {
            return 0;
        }
    }

    /** 新用户注册后自动发送新手教程（复制模板 to_id=0 type=tutorial） */
    public static function welcome($uid)
    {
        if (Setting::get('tutorial_enabled', '1') !== '1') return false;
        $tpl = DB::row("SELECT * FROM " . PREFIX . "messages WHERE type = 'tutorial' LIMIT 1");
        if (!$tpl) {
            $body = "## 欢迎加入\n\n- 首页可查看市场概览与涨跌榜\n- 行情中心可按市场筛选，个股详情支持缩放 K 线与副图\n- 交易中心可模拟买卖\n- 「我的 → 多图表」可在同一页面盯多只股票\n";
            return self::send($uid, '新手教程', $body, 'tutorial', 0, 0, 'md', ['deletable' => 1, 'expires_at' => 0]);
        }
        return self::send($uid, $tpl['title'], $tpl['body'], 'tutorial', 0, 0, $tpl['body_format'] ?: 'md', ['deletable' => 1, 'expires_at' => 0]);
    }

    public static function unreadCount($uid)
    {
        return (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "messages WHERE to_id = ? AND is_read = 0 AND is_deleted = 0", [$uid]);
    }

    /** 轻量 Markdown → HTML（支持 # ## ###、**粗体**、*斜体*、`代码`、- 列表、1. 列表、> 引用、表格、链接、---） */
    public static function render($text)
    {
        $esc = htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
        $lines = preg_split('/\r\n|\r|\n/', $esc);
        $out = '';
        $inCode = false;
        $inUl = false;
        $inOl = false;
        $inTable = false;
        $tableRows = [];

        $flushList = function () use (&$out, &$inUl, &$inOl) {
            if ($inUl) { $out .= "</ul>\n"; $inUl = false; }
            if ($inOl) { $out .= "</ol>\n"; $inOl = false; }
        };
        $flushTable = function () use (&$out, &$inTable, &$tableRows) {
            if (!$inTable) return;
            $out .= '<div class="tbl-wrap"><table class="tbl md-table">';
            $first = true;
            foreach ($tableRows as $row) {
                $cells = array_map('trim', explode('|', trim($row, '| ')));
                if ($first) {
                    $out .= '<thead><tr>';
                    foreach ($cells as $c) $out .= '<th>' . $c . '</th>';
                    $out .= '</tr></thead><tbody>';
                    $first = false;
                } elseif (preg_match('/^\|?\s*:?-{3,}/', $row)) {
                    continue;
                } else {
                    $out .= '<tr>';
                    foreach ($cells as $c) $out .= '<td>' . $c . '</td>';
                    $out .= '</tr>';
                }
            }
            $out .= '</tbody></table></div>';
            $inTable = false;
            $tableRows = [];
        };

        foreach ($lines as $ln) {
            // 代码块
            if (preg_match('/^```/', $ln)) {
                $flushList(); $flushTable();
                if ($inCode) { $out .= "</code></pre>\n"; $inCode = false; }
                else { $out .= '<pre class="md-code"><code>'; $inCode = true; }
                continue;
            }
            if ($inCode) { $out .= $ln . "\n"; continue; }

            $trim = trim($ln);
            if ($trim === '') { $flushList(); $flushTable(); continue; }

            // 表格
            if (preg_match('/^\|.*\|$/', $trim)) {
                $flushList();
                $inTable = true;
                $tableRows[] = $trim;
                continue;
            } else {
                $flushTable();
            }

            // 分隔线
            if (preg_match('/^---+$/', $trim)) { $out .= "<hr>\n"; continue; }

            // 标题
            if (preg_match('/^(#{1,4})\s+(.*)$/', $trim, $m)) {
                $flushList();
                $lv = strlen($m[1]);
                $out .= '<h' . ($lv + 1) . '>' . self::inline($m[2]) . '</h' . ($lv + 1) . ">\n";
                continue;
            }

            // 引用
            if (preg_match('/^&gt;\s*(.*)$/', $trim, $m)) {
                $flushList();
                $out .= '<div class="md-quote">' . self::inline($m[1]) . "</div>\n";
                continue;
            }

            // 无序列表
            if (preg_match('/^[-*+]\s+(.*)$/', $trim, $m)) {
                if ($inOl) { $out .= "</ol>\n"; $inOl = false; }
                if (!$inUl) { $out .= "<ul class=\"md-list\">\n"; $inUl = true; }
                $out .= '<li>' . self::inline($m[1]) . "</li>\n";
                continue;
            }
            // 有序列表
            if (preg_match('/^\d+[.)]\s+(.*)$/', $trim, $m)) {
                if ($inUl) { $out .= "</ul>\n"; $inUl = false; }
                if (!$inOl) { $out .= "<ol class=\"md-list\">\n"; $inOl = true; }
                $out .= '<li>' . self::inline($m[1]) . "</li>\n";
                continue;
            }

            $flushList();
            $out .= '<p>' . self::inline($trim) . "</p>\n";
        }
        $flushList(); $flushTable();
        if ($inCode) $out .= "</code></pre>\n";
        return $out;
    }

    private static function inline($s)
    {
        // 链接 [文本](url)：仅允许 http(s)
        $s = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $s);
        $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
        $s = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $s);
        return $s;
    }
}
