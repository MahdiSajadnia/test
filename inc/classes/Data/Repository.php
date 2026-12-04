<?php
namespace App\Data;

use PDO;
use InvalidArgumentException;

/**
 * لایه‌ی داده‌ی ساده برای یک جدول (CRUD + صفحه‌بندی) — جدا از HTML.
 * نام جدول و ستون‌ها لیست سفید هستند و مقدارها همیشه با prepare/پارامتر می‌روند؛ هیچ ورودی کاربر داخل SQL نمی‌چسبد.
 *
 *   $notes = repo('notes', ['title', 'body', 'noted_at', 'amount']);        // ستون‌های قابل نوشتن
 *   $id  = $notes->insert(['title' => 'الف', 'amount' => 5]);
 *   $notes->update($id, ['title' => 'ب']);
 *   $row = $notes->find($id);
 *   $pg  = $notes->paginate($page, 20, 'title LIKE ?', ['%x%'], 'id DESC');  // ['rows','total','pages','page']
 *   $notes->delete($id);
 * $where / $order فقط از کد شما می‌آیند (نه از کاربر)؛ مقدارها در $args.
 */
class Repository
{
    private $pdo;
    private $table;
    private $columns;
    private $pk;

    public function __construct(PDO $pdo, $table, array $columns, $pk = 'id')
    {
        if (!preg_match('/^\w+$/', $table) || !preg_match('/^\w+$/', $pk)) throw new InvalidArgumentException('نام جدول نامعتبر است');
        foreach ($columns as $c) if (!preg_match('/^\w+$/', $c)) throw new InvalidArgumentException('نام ستون نامعتبر است');
        $this->pdo = $pdo; $this->table = $table; $this->columns = array_values($columns); $this->pk = $pk;
    }

    public function find($id)
    {
        $st = $this->pdo->prepare("SELECT * FROM `{$this->table}` WHERE `{$this->pk}` = ?");
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function all($where = '', array $args = [], $order = '', $limit = 0, $offset = 0)
    {
        $sql = "SELECT * FROM `{$this->table}`" . ($where !== '' ? " WHERE $where" : '') . ($order !== '' ? " ORDER BY $order" : '');
        if ($limit > 0) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . max(0, (int)$offset);
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count($where = '', array $args = [])
    {
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM `{$this->table}`" . ($where !== '' ? " WHERE $where" : ''));
        $st->execute($args);
        return (int)$st->fetchColumn();
    }

    public function paginate($page, $per, $where = '', array $args = [], $order = '')
    {
        $per   = max(1, (int)$per);
        $total = $this->count($where, $args);
        $pages = max(1, (int)ceil($total / $per));
        $page  = min(max(1, (int)$page), $pages);
        return ['rows' => $this->all($where, $args, $order, $per, ($page - 1) * $per), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function insert(array $data)
    {
        $data = $this->only($data);
        if (!$data) throw new InvalidArgumentException('داده‌ی خالی');
        $cols = implode(', ', array_map(function ($c) { return "`$c`"; }, array_keys($data)));
        $st = $this->pdo->prepare("INSERT INTO `{$this->table}` ($cols) VALUES (" . implode(', ', array_fill(0, count($data), '?')) . ')');
        $st->execute(array_values($data));
        return (int)$this->pdo->lastInsertId();
    }

    public function update($id, array $data)
    {
        $data = $this->only($data);
        if (!$data) return 0;
        $set = implode(', ', array_map(function ($c) { return "`$c` = ?"; }, array_keys($data)));
        $st = $this->pdo->prepare("UPDATE `{$this->table}` SET $set WHERE `{$this->pk}` = ?");
        $st->execute(array_merge(array_values($data), [$id]));
        return $st->rowCount();
    }

    public function delete($id)
    {
        $st = $this->pdo->prepare("DELETE FROM `{$this->table}` WHERE `{$this->pk}` = ?");
        $st->execute([$id]);
        return $st->rowCount();
    }

    // فقط ستون‌های مجاز
    private function only(array $data)
    {
        return array_intersect_key($data, array_flip($this->columns));
    }
}
