<?php
/**
 * Thin layer over db_v3.php (which is left unmodified).
 * DB::save() and DB::update() reject empty values, and report failure by
 * return value instead of throwing, so both are handled here.
 */
#[AllowDynamicProperties]
class Model
{
    public $id;
    public $stats;

    public function __construct(public string $table, public array $fillable = []) {}
}

function db_insert(string $table, array $values): int
{
    // Empty values are left out so the column default applies.
    $values = array_filter($values, fn($v) => $v !== '' && $v !== null);
    $m = new Model($table, array_keys($values));
    foreach ($values as $col => $v) {
        $m->$col = $v;
    }
    $id = DB::save($m);
    if (!$id) {
        throw new RuntimeException("Insert into $table failed");
    }
    return (int) $id;
}

function db_modify(string $table, int $id, array $values): void
{
    $filled = array_filter($values, fn($v) => $v !== '' && $v !== null);
    if ($filled) {
        $m = DB::prepare(new Model($table, array_keys($filled)), $id);
        foreach ($filled as $col => $v) {
            $m->$col = $v;
        }
        if (!DB::update($m)) {
            throw new RuntimeException("Update of $table #$id failed");
        }
    }
    // Clearing a column (blank middle name, NULL date) is not possible with DB::update().
    foreach (array_diff_key($values, $filled) as $col => $v) {
        db_run("UPDATE `$table` SET `$col` = ? WHERE `id` = ?", [$v, $id]);
    }
}

function db_find(string $table, int $id): ?array
{
    return DB::find(new Model($table), $id)[0] ?? null;
}

function db_where(string $table, string $col, $val): array
{
    return DB::where(new Model($table), $col, '=', $val);
}

/** For joins, totals and row locks, on the same shared connection. */
function db_run(string $sql, array $params = []): PDOStatement
{
    $st = DB::conn()->prepare($sql);
    $st->execute($params);
    return $st;
}

function db_transaction(callable $fn)
{
    $conn = DB::conn();
    $conn->beginTransaction();
    try {
        $result = $fn();
        $conn->commit();
        return $result;
    } catch (Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
}
