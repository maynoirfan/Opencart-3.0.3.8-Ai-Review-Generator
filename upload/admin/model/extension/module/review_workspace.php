<?php
/**
 * Review Workspace Pro 3.8.11 - data layer (admin only).
 * Synthetic drafts live in their own table and are never written to the native review table.
 */
class ModelExtensionModuleReviewWorkspace extends Model {
    private function t($name) {
        return '`' . DB_PREFIX . $name . '`';
    }

    private function lang() {
        return (int)$this->config->get('config_language_id');
    }

    public function ensureSchema() {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $q = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . 'rw_draft') . "'");
        $q2 = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . 'rw_log') . "'");
        $editorial = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . 'rw_editorial') . "'");
        if (!$q->num_rows || !$q2->num_rows || !$editorial->num_rows) {
            $this->install();
        }
    }

    public function install() {
        $this->db->query("CREATE TABLE IF NOT EXISTS " . $this->t('rw_editorial') . " (
            draft_id INT NOT NULL PRIMARY KEY, source_hash CHAR(64) NOT NULL, published TINYINT NOT NULL DEFAULT 0,
            approved_hash CHAR(64) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        $this->db->query("CREATE TABLE IF NOT EXISTS " . $this->t('rw_draft') . " (
            `draft_id` int(11) NOT NULL AUTO_INCREMENT,
            `batch_id` varchar(32) NOT NULL DEFAULT '',
            `product_id` int(11) NOT NULL,
            `author` varchar(64) NOT NULL,
            `text` text NOT NULL,
            `rating` tinyint(1) NOT NULL,
            `language` varchar(8) NOT NULL DEFAULT '',
            `tone` varchar(16) NOT NULL DEFAULT '',
            `length` varchar(16) NOT NULL DEFAULT '',
            `model` varchar(200) NOT NULL DEFAULT '',
            `status` tinyint(1) NOT NULL DEFAULT 0,
            `text_hash` char(32) NOT NULL,
            `sample_date` datetime NOT NULL,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`draft_id`),
            KEY `product_id` (`product_id`),
            KEY `status` (`status`),
            KEY `product_hash` (`product_id`,`text_hash`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        $this->db->query("CREATE TABLE IF NOT EXISTS " . $this->t('rw_log') . " (
            `log_id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL DEFAULT 0,
            `action` varchar(40) NOT NULL,
            `detail` varchar(500) NOT NULL DEFAULT '',
            `tokens_in` int(11) NOT NULL DEFAULT 0,
            `tokens_out` int(11) NOT NULL DEFAULT 0,
            `cost` decimal(12,6) NOT NULL DEFAULT 0,
            `date_added` datetime NOT NULL,
            PRIMARY KEY (`log_id`),
            KEY `date_added` (`date_added`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    }

    /* ---------- logging & stats ---------- */

    public function addLog($action, $detail, $in = 0, $out = 0, $cost = 0) {
        $this->db->query("INSERT INTO " . $this->t('rw_log') . " SET user_id = '" . (int)$this->user->getId() . "', action = '" . $this->db->escape(substr($action, 0, 40)) . "', detail = '" . $this->db->escape(substr($detail, 0, 500)) . "', tokens_in = '" . (int)$in . "', tokens_out = '" . (int)$out . "', cost = '" . (float)$cost . "', date_added = NOW()");
    }

    public function getLogs($start, $limit) {
        return $this->db->query("SELECT l.*, u.username FROM " . $this->t('rw_log') . " l LEFT JOIN `" . DB_PREFIX . "user` u ON (l.user_id = u.user_id) ORDER BY l.log_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows;
    }

    public function getUsage($days = 30) {
        $r = $this->db->query("SELECT COALESCE(SUM(tokens_in),0) AS tin, COALESCE(SUM(tokens_out),0) AS tout, COALESCE(SUM(cost),0) AS cost, COUNT(*) AS calls FROM " . $this->t('rw_log') . " WHERE tokens_in + tokens_out > 0 AND date_added >= DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY)");
        return $r->row;
    }

    public function getStats() {
        $s = array();
        $r = $this->db->query("SELECT COUNT(*) AS total, COALESCE(SUM(status = 1),0) AS published, COALESCE(SUM(status = 0),0) AS pending FROM `" . DB_PREFIX . "review`")->row;
        $s['total'] = (int)$r['total'];
        $s['published'] = (int)$r['published'];
        $s['pending'] = (int)$r['pending'];
        $d = $this->db->query("SELECT COALESCE(SUM(status = 0),0) AS active, COALESCE(SUM(status = 1),0) AS rejected FROM " . $this->t('rw_draft'))->row;
        $s['drafts'] = (int)$d['active'];
        $s['rejected'] = (int)$d['rejected'];
        $s['ratings'] = array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0);
        foreach ($this->db->query("SELECT rating, COUNT(*) AS c FROM `" . DB_PREFIX . "review` WHERE status = 1 GROUP BY rating")->rows as $row) {
            if (isset($s['ratings'][(int)$row['rating']])) {
                $s['ratings'][(int)$row['rating']] = (int)$row['c'];
            }
        }
        return $s;
    }

    /* ---------- product helpers ---------- */

    public function searchProducts($term, $limit = 15) {
        $sql = "SELECT p.product_id, p.model, pd.name FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id = pd.product_id AND pd.language_id = '" . $this->lang() . "') WHERE pd.name LIKE '%" . $this->db->escape(addcslashes($term, '%_')) . "%' ORDER BY pd.name ASC LIMIT " . (int)$limit;
        return $this->db->query($sql)->rows;
    }

    public function getCategoryProducts($category_id, $limit = 200) {
        $sql = "SELECT DISTINCT p.product_id, pd.name FROM `" . DB_PREFIX . "category_path` cp INNER JOIN `" . DB_PREFIX . "product_to_category` p2c ON (cp.category_id = p2c.category_id) INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = p2c.product_id) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id = pd.product_id AND pd.language_id = '" . $this->lang() . "') WHERE cp.path_id = '" . (int)$category_id . "' ORDER BY pd.name ASC LIMIT " . (int)$limit;
        return $this->db->query($sql)->rows;
    }

    public function getProductContext($product_id) {
        $l = $this->lang();
        $q = $this->db->query("SELECT p.product_id, p.model, pd.name, pd.description, pd.meta_description FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id = pd.product_id AND pd.language_id = '" . $l . "') WHERE p.product_id = '" . (int)$product_id . "'");
        if (!$q->num_rows) {
            return array();
        }
        $row = $q->row;
        return $row;
    }

    public function productExists($product_id) {
        return (bool)$this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE product_id = '" . (int)$product_id . "'")->num_rows;
    }

    /* ---------- duplicate detection ---------- */

    public function normalize($text) {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $text);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function reviewWords($text) {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        // Compare spaced words and individual characters in Chinese and Japanese text.
        $text = preg_replace('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', ' $0 ', $text);
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $text, $words);
        return $words[0];
    }

    private function wordPairs($words) {
        $pairs = array();
        for ($i = 1; $i < count($words); $i++) {
            $pair = $words[$i - 1].' '.$words[$i];
            $pairs[$pair] = ($pairs[$pair] ?? 0) + 1;
        }
        return $pairs;
    }

    private function reviewNumbers($text) {
        preg_match_all('/\p{N}+(?:[.,-]\p{N}+)*/u', $text, $numbers);
        sort($numbers[0], SORT_STRING);
        return $numbers[0];
    }

    public function isDuplicate($product_id, $text, $evidence = '') {
        $pid = (int)$product_id;
        $drafts = $this->t('rw_draft');
        $hash = md5($this->normalize($text));
        $words = $this->reviewWords($text);
        $numbers = $this->reviewNumbers($text);
        $pairs = $this->wordPairs($words);
        $withoutEvidence = $evidence !== '' && strpos($text, $evidence) !== false
            ? $this->wordPairs($this->reviewWords(str_replace($evidence, ' ', $text))) : null;

        // Reuse indexed hashes to find older drafts. Compare the text before declaring a match.
        $candidates = $this->db->query("SELECT `text` FROM $drafts WHERE product_id=$pid AND text_hash='$hash'")->rows;
        $recentDrafts = $this->db->query("SELECT `text` FROM $drafts WHERE product_id=$pid AND text_hash<>'$hash' ORDER BY draft_id DESC LIMIT 100")->rows;
        $recentReviews = $this->db->query("SELECT `text` FROM " . $this->t('review') . " WHERE product_id=$pid ORDER BY review_id DESC LIMIT 100")->rows;
        foreach (array_merge($candidates, $recentDrafts, $recentReviews) as $row) {
            $other = html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8');
            if ($numbers !== $this->reviewNumbers($other)) continue;
            $otherWords = $this->reviewWords($other);
            if ($words === $otherWords) return true;

            $left = $pairs;
            if ($withoutEvidence !== null && strpos($other, $evidence) !== false) {
                // A shared source quote is expected. Judge the surrounding prose.
                $left = $withoutEvidence;
                $otherWords = $this->reviewWords(str_replace($evidence, ' ', $other));
            }
            $right = $this->wordPairs($otherWords);
            $overlap = 0;
            foreach (array_intersect_key($left, $right) as $pair => $frequency) {
                $overlap += min($frequency, $right[$pair]);
            }
            if ($overlap >= 8 && $overlap >= 0.8 * max(array_sum($left), array_sum($right))) return true;
        }
        return false;
    }

    /* ---------- synthetic drafts ---------- */

    public function addDraft($d, $evidence = '') {
        // Hold the same lock for the duplicate check and insert across admin sessions.
        $lock = fopen(DIR_STORAGE.'review_workspace_draft.lock', 'c');
        if (!$lock) throw new Exception('Cannot open the draft save lock.');
        try {
            if (!flock($lock, LOCK_EX)) throw new Exception('Cannot acquire the draft save lock.');
            if ($this->isDuplicate($d['product_id'], $d['text'], $evidence)) return false;

            $this->db->query('START TRANSACTION');
            try {
                $this->db->query("INSERT INTO " . $this->t('rw_draft') . " SET batch_id = '" . $this->db->escape($d['batch_id']) . "', product_id = '" . (int)$d['product_id'] . "', author = '" . $this->db->escape($d['author']) . "', `text` = '" . $this->db->escape($d['text']) . "', rating = '" . (int)$d['rating'] . "', language = '" . $this->db->escape($d['language']) . "', tone = '" . $this->db->escape($d['tone']) . "', length = '" . $this->db->escape($d['length']) . "', model = '" . $this->db->escape($d['model']) . "', status = 0, text_hash = '" . md5($this->normalize($d['text'])) . "', sample_date = '" . $this->db->escape($d['sample_date']) . "', date_added = NOW()");
                $id = (int)$this->db->getLastId();
                $this->db->query("INSERT INTO ".$this->t('rw_editorial')." SET draft_id=$id, source_hash='".$this->db->escape($d['source_hash'])."'");
                $this->db->query('COMMIT');
                return true;
            } catch (Throwable $error) {
                $this->db->query('ROLLBACK');
                throw $error;
            }
        } finally {
            fclose($lock);
        }
    }

    public function publishEditorial($ids, $versions, $show) {
        $list = $this->idList($ids);
        if (!$list || !is_array($versions)) return 0;
        $d = $this->t('rw_draft');
        $e = $this->t('rw_editorial');
        if (!$show) {
            $this->db->query("UPDATE $e SET published=0 WHERE draft_id IN ($list)");
            return $this->db->countAffected();
        }
        $count = 0;
        foreach ($this->db->query("SELECT d.*, e.source_hash FROM $d d JOIN $e e ON e.draft_id=d.draft_id WHERE d.status=0 AND d.draft_id IN ($list)")->rows as $row) {
            $id = (int)$row['draft_id'];
            $pid = (int)$row['product_id'];
            $hash = hash('sha256', $row['text']);
            if (($versions[$id] ?? '') !== $hash) continue;
            $ctx = $this->getProductContext($pid);
            if (!$ctx || $row['source_hash'] !== hash('sha256', json_encode(array($pid,$ctx['name'],$ctx['model'],$ctx['description'])))) continue;
            $this->db->query("UPDATE $e e JOIN $d d ON d.draft_id=e.draft_id SET e.published=1,e.approved_hash='$hash'
                WHERE e.draft_id=$id AND d.status=0 AND BINARY d.text='".$this->db->escape($row['text'])."'");
            $count += $this->db->countAffected();
        }
        return $count;
    }

    private function draftWhere($f) {
        $w = " WHERE 1";
        if (isset($f['status']) && $f['status'] !== 'all') {
            $w .= " AND d.status = '" . (int)$f['status'] . "'";
        }
        if (!empty($f['product_id'])) {
            $w .= " AND d.product_id = '" . (int)$f['product_id'] . "'";
        }
        if (!empty($f['q'])) {
            $like = $this->db->escape(addcslashes($f['q'], '%_'));
            $w .= " AND (d.author LIKE '%" . $like . "%' OR d.`text` LIKE '%" . $like . "%')";
        }
        return $w;
    }

    public function getDrafts($f, $start, $limit) {
        $rows = $this->db->query("SELECT d.*, e.published, e.source_hash, pd.name AS product FROM " . $this->t('rw_draft') . " d LEFT JOIN ".$this->t('rw_editorial')." e ON e.draft_id=d.draft_id LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (d.product_id = pd.product_id AND pd.language_id = '" . $this->lang() . "')" . $this->draftWhere($f) . " ORDER BY d.draft_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows;
        foreach ($rows as &$row) $row['revision'] = hash('sha256', $row['text']);
        return $rows;
    }

    public function getDraftsForExport($f, $limit = 5000) {
        return $this->getDrafts($f, 0, $limit);
    }

    public function updateDraft($id, $author, $text, $rating) {
        $this->publishEditorial(array($id), array(), false);
        $this->db->query("UPDATE " . $this->t('rw_draft') . " SET author = '" . $this->db->escape($author) . "', `text` = '" . $this->db->escape($text) . "', rating = '" . (int)$rating . "', text_hash = '" . md5($this->normalize($text)) . "' WHERE draft_id = '" . (int)$id . "'");
    }

    private function idList($ids) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
        return $ids ? implode(',', array_slice($ids, 0, 500)) : '';
    }

    public function setDraftStatus($ids, $status) {
        $this->publishEditorial($ids, array(), false);
        $list = $this->idList($ids);
        if ($list !== '') {
            $this->db->query("UPDATE " . $this->t('rw_draft') . " SET status = '" . (int)$status . "' WHERE draft_id IN (" . $list . ")");
        }
        return $list === '' ? 0 : $this->db->countAffected();
    }

    public function deleteDrafts($ids) {
        $list = $this->idList($ids);
        if ($list !== '') {
            $this->db->query("DELETE FROM ".$this->t('rw_editorial')." WHERE draft_id IN ($list)");
            $this->db->query("DELETE FROM " . $this->t('rw_draft') . " WHERE draft_id IN (" . $list . ")");
        }
        return $list === '' ? 0 : $this->db->countAffected();
    }

    /* ---------- native reviews (genuine reviews only) ---------- */

    private function reviewWhere($f) {
        $w = " WHERE 1";
        if (isset($f['status']) && ($f['status'] === '0' || $f['status'] === '1')) {
            $w .= " AND r.status = '" . (int)$f['status'] . "'";
        }
        if (!empty($f['product'])) {
            $w .= " AND pd.name LIKE '%" . $this->db->escape(addcslashes($f['product'], '%_')) . "%'";
        }
        if (!empty($f['rating'])) {
            $w .= " AND r.rating = '" . (int)$f['rating'] . "'";
        }
        if (!empty($f['q'])) {
            $like = $this->db->escape(addcslashes($f['q'], '%_'));
            $w .= " AND (r.author LIKE '%" . $like . "%' OR r.`text` LIKE '%" . $like . "%')";
        }
        if (!empty($f['from'])) {
            $w .= " AND DATE(r.date_added) >= '" . $this->db->escape($f['from']) . "'";
        }
        if (!empty($f['to'])) {
            $w .= " AND DATE(r.date_added) <= '" . $this->db->escape($f['to']) . "'";
        }
        return $w;
    }

    public function getReviews($f, $start, $limit) {
        return $this->db->query("SELECT r.review_id, r.product_id, r.author, r.`text`, r.rating, r.status, r.date_added, pd.name AS product FROM `" . DB_PREFIX . "review` r LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (r.product_id = pd.product_id AND pd.language_id = '" . $this->lang() . "')" . $this->reviewWhere($f) . " ORDER BY r.review_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows;
    }

    public function setReviewStatus($ids, $status) {
        $list = $this->idList($ids);
        $affected = 0;
        if ($list !== '') {
            $rated = $status ? ' AND rating BETWEEN 1 AND 5' : '';
            $this->db->query("UPDATE `" . DB_PREFIX . "review` SET status = '" . (int)$status . "', date_modified = NOW() WHERE review_id IN (" . $list . ")" . $rated);
            $affected = $this->db->countAffected();
            $this->cache->delete('product');
        }
        return $affected;
    }

    public function deleteReviews($ids) {
        $list = $this->idList($ids);
        if ($list !== '') {
            $this->db->query("DELETE FROM `" . DB_PREFIX . "review` WHERE review_id IN (" . $list . ")");
            $this->cache->delete('product');
        }
        return $list === '' ? 0 : $this->db->countAffected();
    }

    /** Insert a GENUINE customer review as pending. $text and $author must already be HTML-encoded (OpenCart convention). */
    public function addPendingReview($product_id, $author, $text, $rating, $date) {
        $this->db->query("INSERT INTO `" . DB_PREFIX . "review` SET author = '" . $this->db->escape($author) . "', product_id = '" . (int)$product_id . "', customer_id = '0', `text` = '" . $this->db->escape($text) . "', rating = '" . (int)$rating . "', status = '0', date_added = '" . $this->db->escape($date) . "', date_modified = NOW()");
        $this->cache->delete('product');
    }

    public function isEditorialReviewInput($productId, $text, $draftId, $markedEditorial) {
        $normalized = $this->normalize($text);
        $hash = md5($normalized);
        $productId = (int)$productId;
        $draftId = (int)$draftId;
        $condition = "(product_id=$productId AND text_hash='$hash')";
        if ($draftId > 0) $condition .= " OR draft_id=$draftId";
        $matches = $this->db->query("SELECT draft_id, `text` FROM " . $this->t('rw_draft') . " WHERE " . $condition)->rows;
        $replaced = false;
        foreach ($matches as $row) {
            if ($this->normalize($row['text']) === $normalized) return true;
            if ((int)$row['draft_id'] === $draftId) $replaced = true;
        }
        return $markedEditorial && !$replaced;
    }

    public function reviewTextExists($product_id, $plain) {
        $hash = md5($this->normalize($plain));
        foreach ($this->db->query("SELECT `text` FROM `" . DB_PREFIX . "review` WHERE product_id = '" . (int)$product_id . "' ORDER BY review_id DESC LIMIT 300")->rows as $r) {
            if (md5($this->normalize(html_entity_decode($r['text'], ENT_QUOTES, 'UTF-8'))) === $hash) {
                return true;
            }
        }
        return false;
    }
}
