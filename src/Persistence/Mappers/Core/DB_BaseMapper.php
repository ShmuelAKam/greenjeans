<?php

namespace ShmuelAKam\Greenjeans\Persistence\Mappers\Core;

use PDO;
use PDOStatement;
use ShmuelAKam\Greenjeans\Persistence\Manage\DB_Persistor;

/**
 * Base class for all mappers.
 * Each mapper refers to a single main table**, with a specific ID column.
 * Defines generic behavior for the table with functions to select a row, delete
 * a row, and check if a row exists. All other query statements go into two cache
 * arrays. The key for the array is determined by the exact query type and the
 * relevant column(s).
 *
 * The first  cache ::$dynamicStmts
 *      The statement queries in this cache refer to various operations on the
 *      specific table. Mostly those that do NOT refer to the ID column.
 *
 * The second cache ::$countTableStmts Count rows in ANY table, using any column.
 *      This is used with regard to sub-tables. Because these queries can refer
 *      to any table, they are part of a static cache, so they can be reused by
 *      other mappers.
 *
 * ** Higher-level objects, that have additional related tables, delegate the work
 *    on them to sub-mappers. These sub-mappers are members of these class.
 */
abstract class DB_BaseMapper
{
    /**
     * @var \PDO This is the global PDO object used throughout the package.
     */
    private PDO    $pdo;

    /**
     * @var int run_ID defined at the beginning of the run. Is used throughout
     *          the persistence layer to define a "unit of work".
     */
    private int    $runID;

    /**
     * @var string  Name of main table for this mapper. Mappers of PODOs have only
     *              one table. While the higher level objects, typically also
     *              relate to various link tables.
     */
    protected string $tableName;

    /**
     * @var string  Name of column holding the table's primary ID.
     */
    protected string $idColumn;

    /**
     * @var \PDOStatement Check if value exists in table.
     */
    private PDOStatement $queryExists;

    /**
     * @var \PDOStatement Delete row.
     */
    private PDOStatement $queryDeleteById;

    /**
     * @var \PDOStatement Select row.
     */
    private PDOStatement $querySelect;

    //--------------------------------------------------------------
    // Two caches of prepared statements for the table.

    /**
     * @var array <string, \PDOStatement>
     * Cache for all dynamic column queries.
     * The array key format is: {$table}:{$column}
     */
    private array $dynamicStmts = [];

    /**
     * @var array <string, \PDOStatement>
     * Cache specific for the generic countTableRows queries. These use any
     * TABLE-column combinations. So they don't belong in $dynamicStmts. This
     * is also why this table is static (these queries can apply across mappers).
     * The array key format is: {$table}:{$column}
     */
    private static array $countTableStmts = [];

    //--------------------------------------------------------------

    /**
     * Constructor.
     * @param PDO    $pdo     Global PDO used throughout the persistence layer.
     * @param int    $run_id  defined at the beginning of the run. It is used
     *                        throughout the persistence layer to define a "unit
     *                        of work".
     * @param string $tableName  Name of main table for this mapper.
     * @param string $idColumn   Primary ID column of the table.
     */
    protected function __construct(PDO $pdo, int $run_id, string $tableName, string $idColumn)
    {
        $this->pdo       = $pdo;
        $this->runID     = $run_id;
        $this->tableName = $tableName;
        $this->idColumn  = $idColumn;

        // Create basic statements for table.

        if ($tableName != '')
        {
            // The only mapper that does NOT have a table name is the DB_LinkTableMapper.
            // It does NOT need these predefined queries, as it has it's own cache.

            // 1. Primary EXISTS
            $sql               = "SELECT 1 FROM `$tableName` WHERE `$idColumn` = :val AND run_id = :run_id LIMIT 1";
            $this->queryExists = $pdo->prepare($sql);

            // 2. Primary DELETE
            $sql = "DELETE FROM `$tableName` WHERE `$idColumn` = :val AND run_id = :run_id";

            $this->queryDeleteById = $pdo->prepare($sql);

            // 3. Select a full row.
            $sql = "SELECT * FROM `$tableName` WHERE `$idColumn` = :val AND run_id = :run_id LIMIT 1";

            $this->querySelect = $pdo->prepare($sql);
        }
    }

    /**
     * Check if a record exists by the main ID column.
     */
    protected function exists(mixed $id): bool
    {
        $this->executeWithBinds($this->queryExists, [':val' => $id]);

        return (bool) $this->queryExists->fetchColumn();
    }

    /**
     * Delete a record by the main ID column.
     * @param mixed $id ID of single row to delete.
     */
    public function deleteById(mixed $id): void
    {
        if (!$id)
        {
            return;
        }

        $this->executeWithBinds($this->queryDeleteById, [':val' => $id]);
    }

    /**
     * Generic Delete: Delete rows where $column = $value.
     * Useful for cleaning up child collections that have a single value (i.e.
     * NOT a link-table).
     * @param string $column  ANY column in the table.
     * @param mixed  $value   Requested column value.
     */
    public function deleteBy(string $column, mixed $value): void
    {
        $sql  = "DELETE FROM `{$this->tableName}` WHERE `{$column}` = :val AND run_id = :run_id";
        $stmt = $this->getDynamicStatement('del', $column, $sql);

        $this->executeWithBinds($stmt, [':val' => $value]);
    }

    /**
     * Generic Count: Count rows where $column = $value. This query can NOT be made
     * generic, because the column-name is itself a parameter.  Useful for checking
     * relationship density (e.g. profiles in a project).
     * @param string $column  ANY column in the table.
     * @param mixed  $value   Requested column value.
     */
    public function countBy(string $column, mixed $value): int
    {
        $sql  = "SELECT COUNT(*) FROM `{$this->tableName}` WHERE `{$column}` = :val AND run_id = :run_id";
        $stmt = $this->getPDO()->prepare($sql);

        $this->executeWithBinds($stmt, [':val' => $value]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Counts rows in a generic table and column. Because this function uses
     * generic TABLE and column names, it caches its statements in a dedicates
     * table {@see ::$countTableStmts} that uses "{table}:{column}" as its key.
     * @param string $table   Table name.
     * @param string $column  ANY column in the table.
     * @param mixed  $value   Requested column value.
     * @return int   Number of rows found.
     */
    public function countTableRows(string $table, string $column, mixed $value): int
    {
        $cacheKey = "{$table}:{$column}";

        if (!isset(self::$countTableStmts[$cacheKey]))
        {
            $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = :val AND run_id = :run_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':run_id', $this->getRunID(), PDO::PARAM_INT);

            self::$countTableStmts [$cacheKey] = $stmt;
        }

        $stmt = self::$countTableStmts [$cacheKey];
        $stmt->bindValue(':val', $value);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Check if table has at least one row for the value.
     * @param string $table   Table name.
     * @param string $column  ANY column in the table.
     * @param mixed  $value   Requested column value.
     * @return bool  TRUE when rows found.
     */
    protected function tableHasRows(string $table, string $column, mixed $value): bool
    {
        return ($this->countTableRows($table, $column, $value) > 0);
    }

    /**
     * Read a single row by the primary ID column.
     * @param int|string $id
     * @return array <string, string>|NULL
     */
    public function readArray(int|string $id): ?array
    {
        $this->executeWithBinds($this->querySelect, [ ':val' => $id ]);

        $row = $this->querySelect->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    //------------------------------------------------------
    // Returns raw associative arrays.

    /**
     * Generic Read: Fetch ALL rows where $column = $value.
     * Optional $orderBy parameter ensures deterministic sorting.
     * @param string      $column    ANY column in the table.
     * @param mixed       $value     Requested column value.
     * @param string|null $orderBy   Optional column to sort by (defaults to$targetCol).
     * @param string      $orderDir  Sort direction ('ASC' or 'DESC').
     * @return array <array <string, string|int>> Array of rows.
     */
    protected function readAllBy(
        string  $column,
        mixed   $value,
        ?string $orderBy = null,
        string  $orderDir = 'ASC',
    ): array {
        $sql = "SELECT * FROM `{$this->tableName}` WHERE `{$column}` = :val AND run_id = :run_id";

        if ($orderBy !== null)
        {
            $dir = strtoupper($orderDir) === 'DESC' ? 'DESC' : 'ASC';
            $sql .= " ORDER BY `{$orderBy}` {$dir}";
        }

        $cacheKey = 'sel_all_';
        if ($orderBy !== null)
        {
            $cacheKey .= '_' . $orderBy . '_' . $orderDir;
        }

        $stmt = $this->getDynamicStatement($cacheKey, $column, $sql);

        $this->executeWithBinds($stmt, [':val' => $value]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Generic Read Column: Fetch a single specified column for all rows where
     * $column = $value. Optional $orderBy parameter ensures deterministic sorting
     * (defaults to $targetCol if not provided).
     *
     * Returns a flat array of column values.
     *
     * @param string      $column    The WHERE clause column name.
     * @param mixed       $value     The value to match against.
     * @param string      $targetCol The column to SELECT and return.
     * @param string|null $orderBy   Optional column to sort by (defaults to$targetCol).
     * @param string      $orderDir  Sort direction ('ASC' or 'DESC').
     * @return array <string|int>     Flat array of scalar column values.
     */
    protected function readColBy(
        string  $column,
        mixed   $value,
        string  $targetCol,
        ?string $orderBy = null,
        string  $orderDir = 'ASC',
    ): array {
        $sortCol = $orderBy ?? $targetCol;
        $dir     = strtoupper($orderDir) === 'DESC' ? 'DESC' : 'ASC';

        $sql = "SELECT `{$targetCol}` FROM `{$this->tableName}` WHERE `{$column}` = :val AND run_id = :run_id ORDER BY `{$sortCol}` {$dir}";

        $cacheKey = "sel_col_{$targetCol}_{$sortCol}_{$dir}";

        $stmt = $this->getDynamicStatement($cacheKey, $column, $sql);

        $this->executeWithBinds($stmt, [':val' => $value]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Rename column names from DB reply to object parameter names.
     * @param array <string, string> $rowArray Array returned from DB read query.
     * @param array <string, string> $columnMap  Map of needed name changes. For example
     * the document ID column in the database is called doc_id. But the
     * object calls it 'id'. So the map is:
     *      [ 'doc_id' => 'id', ... ]
     * @return array <string, string> the row with any required changes in key names.
     */
    protected function mapColumns(array $rowArray, array $columnMap): array
    {
        $mapped = [];

        foreach ($rowArray as $DBName => $DBValue)
        {
            $objectName = $columnMap [$DBName] ?? $DBName;

            $mapped [$objectName] = $DBValue;
        }

        return $mapped;
    }

    //------------------------------------------------------

    /**
     * Manage cache of dynamics statements.
     * The first two parameters define the key for the statement in the cache.
     * @param string  $prefix
     * @param string  $column
     * @param string  $sql     SQL statement to use.
     * @return \PDOStatement
     */
    private function getDynamicStatement(string $prefix, string $column, string $sql): \PDOStatement
    {
        $key = $prefix . '_' . $column;

        if (!isset($this->dynamicStmts[$key]))
        {
            // There's no prepared statement in the cache. Make it and add to cache.

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':run_id', $this->getRunID(), PDO::PARAM_INT);

            $this->dynamicStmts[$key] = $stmt;
        }

        return $this->dynamicStmts[$key];
    }

    /**
     * Generic function to execute prepared query after binding all parameters,
     * after inferring their type. Optionally binds 'run_id' param to all queries.
     *
     * @param PDOStatement          $stmt   Prepared statement to bind and execute.
     * @param array <string, mixed> $params Parameters that need to be binded.
     * @param bool                  $bindRunID When true (default) also bind run_id.
     * @return bool True when execute was successful.
     */
    protected function executeWithBinds(PDOStatement $stmt, array $params, bool $bindRunID = true): bool
    {
        if ($bindRunID)
        {
            $params ['run_id'] = $this->getRunID();
        }

        foreach ($params as $key => $value)
        {
            // Default to string
            $type = PDO::PARAM_STR;

            // Infer the type dynamically
            if (is_bool($value))
            {
                $type = PDO::PARAM_BOOL;
            }
            elseif (is_null($value))
            {
                $type = PDO::PARAM_NULL;
            }
            elseif (is_int($value))
            {
                $type = PDO::PARAM_INT;
            }

            // Ensure keys have colons.
            $bindKey = str_starts_with($key, ':') ? $key : ':' . $key;

            $stmt->bindValue($bindKey, $value, $type);
        }

        return $stmt->execute();
    }

    //------------------------------------------------------
    // Getters.

    protected function getPDO(): PDO
    {
        return $this->pdo;
    }

    protected function getRunID(): int
    {
        return $this->runID;
    }

    /**
     * Returns the mapper based on the provided class name (or object). In this
     * case it is used to get the mappers of the sub-objects of the higher-level
     * mappers.
     * @param string|object $target FQCN API Class-name or object to get mapper for.
     * @return mixed Mapper object.
     */
    protected function getMapper(string|object $target): mixed
    {
        return DB_Persistor::getInstance()->getMapper($target);
    }

    //------------------------------------------------------

    /**
     * Dumps ENTIRE contents of table to screen, in nice table format.
     * @internal for debug.
     * @param string $tableName
     * @param string $id
     * @param string $idColumn
     */
    public function dumpTable(string $tableName, string $id = '', string $idColumn = 'rowid'): void
    {
        if ($id !== '')
        {
            $sql  = "SELECT * FROM `$tableName` WHERE `$idColumn` = :id";
            $stmt = $this->getPDO()->prepare($sql);
            $stmt->execute([':id' => $id]);
        }
        else
        {
            $sql  = "SELECT * FROM `$tableName`";
            $stmt = $this->getPDO()->query($sql);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows))
        {
            echo "No data found in table \"{$tableName}\".\n";
            return;
        }

        // Fetch column headers
        $columns = array_keys($rows[0]);

        // Calculate maximum width required for each column
        $colWidths = [];
        foreach ($columns as $col)
        {
            $colWidths[$col] = strlen($col);
        }

        foreach ($rows as $row)
        {
            foreach ($columns as $col)
            {
                $valLen = strlen((string) ($row[$col] ?? 'NULL'));
                if ($valLen > $colWidths[$col])
                {
                    $colWidths[$col] = $valLen;
                }
            }
        }

        // Generate ASCII border line
        $border = '+';
        foreach ($colWidths as $width)
        {
            $border .= str_repeat('-', $width + 2) . '+';
        }
        $border .= "\n";

        $numRows = count($rows);
        echo "\n\nTable: $tableName ($numRows rows):\n";

        // Print Header
        echo $border . '|';
        foreach ($columns as $col)
        {
            echo ' ' . str_pad($col, $colWidths[$col]) . ' |';
        }
        echo "\n" . $border;

        // Print Rows
        foreach ($rows as $row)
        {
            echo '|';
            foreach ($columns as $col)
            {
                $val = $row[$col] ?? 'NULL';
                echo ' ' . str_pad((string) $val, $colWidths[$col]) . ' |';
            }
            echo "\n";
        }

        echo $border;
    }

    //------------------------------------------------------

    /**
     * Transaction wrapper for function.
     * @param callable $fn
     * @return mixed
     */
    protected function runInTransaction(callable $fn): mixed
    {
        $pdo                = $this->getPDO();
        $startedTransaction = !$pdo->inTransaction();

        if ($startedTransaction)
        {
            $pdo->beginTransaction();
        }

        try
        {
            //----------------------------------------
            // Actual work is done here.

            $result = $fn();
            //----------------------------------------

            if ($startedTransaction)
            {
                $pdo->commit();
            }

            return $result;
        }
        catch (\Throwable $e)
        {
            if ($startedTransaction)
            {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
