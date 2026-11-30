<?php

namespace ShmuelAKam\Greenjeans\Persistence\Mappers\Data;

use PDO;
use PDOStatement;
use ShmuelAKam\Greenjeans\Api\Data\API_Name;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_BaseMapper;

/**
 * DB_NameMapper
 * Handles persistence for the API_Name sub-object. Stored in geni_profile_names_localized.
 * The Nicknames field are stored as a comma-separated string per the makeParamArray logic.
 *
 * The CRUD functions that handle a SINGLE row, all take a second parameter: locale.
 * That is why this mapper has its own SQL queries rather than using the default
 * ones in DB_BaseMapper.
 */
class DB_NameMapper extends DB_BaseMapper
{
    private PDOStatement $queryInsert;  // UPSERT.
    private PDOStatement $queryRead;
    private PDOStatement $queryDelete;

    /**
     * @param PDO $pdo
     * @param int $run_id
     */
    public function __construct(PDO $pdo, int $run_id)
    {
        parent::__construct($pdo, $run_id, 'geni_profile_names_localized', 'profile_id');

        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        $baseSql = "INSERT INTO geni_profile_names_localized (
                    profile_id, locale, display_name, first_name, last_name, maiden_name,
                    middle_name, suffix, nicknames, title, run_id
                ) VALUES (
                    :profile_id, :locale, :display_name, :first_name, :last_name, :maiden_name,
                    :middle_name, :suffix, :nicknames, :title, :run_id
                )";

        $sql = match ($driver)
        {
            'sqlite' => $baseSql . "
            ON CONFLICT (profile_id, locale, run_id) DO UPDATE SET
                display_name = EXCLUDED.display_name,
                first_name   = EXCLUDED.first_name,
                last_name    = EXCLUDED.last_name,
                maiden_name  = EXCLUDED.maiden_name,
                middle_name  = EXCLUDED.middle_name,
                suffix       = EXCLUDED.suffix,
                nicknames    = EXCLUDED.nicknames,
                title        = EXCLUDED.title",

            'mysql' => $baseSql . "
            AS new_vals ON DUPLICATE KEY UPDATE
                display_name = new_vals.display_name,
                first_name   = new_vals.first_name,
                last_name    = new_vals.last_name,
                maiden_name  = new_vals.maiden_name,
                middle_name  = new_vals.middle_name,
                suffix       = new_vals.suffix,
                nicknames    = new_vals.nicknames,
                title        = new_vals.title",

            default => throw new \RuntimeException("Unsupported PDO driver: {$driver}"),
        };

        $this->queryInsert = $pdo->prepare($sql);
        $this->queryInsert->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "SELECT * FROM `geni_profile_names_localized` WHERE `profile_id` = :profile_id AND 'locale' = :locale AND run_id = :run_id";

        $this->queryRead = $pdo->prepare($sql);
        $this->queryRead->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "DELETE   FROM `geni_profile_names_localized` WHERE `profile_id` = :profile_id AND 'locale' = :locale AND run_id = :run_id";

        $this->queryDelete = $pdo->prepare($sql);
        $this->queryDelete->bindValue(':run_id', $run_id, PDO::PARAM_INT);
    }

    //------------------------------------------------------

    /**
     * CREATE / UPDATE: Persist a new name.
     * @param API_Name $name
     * @param string   $profileID
     * @param string   $locale
     * @return int The generated ID.
     */
    public function save(API_Name $name, string $profileID, string $locale): int
    {
        $v = $name->makeParamArray();

        $this->executeWithBinds($this->queryInsert, [
            'profile_id'   => $profileID,
            'locale'       => $locale,
            'display_name' => $v ['display_name'] ?? null,
            'first_name'   => $v ['first_name'] ?? null,
            'last_name'    => $v ['last_name'] ?? null,
            'maiden_name'  => $v ['maiden_name'] ?? null,
            'middle_name'  => $v ['middle_name'] ?? null,
            'suffix'       => $v ['suffix'] ?? null,
            'nicknames'    => $v ['nicknames'] ?? null,
            'title'        => $v ['title'] ?? null
        ]);

        return (int) $this->getPDO()->lastInsertId();
    }

    /**
     * READ the name for a specific locale.
     * @param string  $profileID
     * @param string  $locale
     * @return API_Name object.
     */
    public function read(string $profileID, string $locale): ?API_Name
    {
        $this->executeWithBinds($this->queryRead, [
            'profile_id' => $profileID,
            'locale'     => $locale,
        ]);

        $nameRow = $this->queryRead->fetch(PDO::FETCH_ASSOC);

        if (!$nameRow)
        {
            return null;
        }

        return API_Name::newFromArray($nameRow);
    }

    /**
     * DELETE the name for a specific locale.
     * Can't use generic delete because it takes two parameters.
     * @param string  $profileID
     * @param string  $locale
     */
    public function delete(string $profileID, string $locale): void
    {
        $this->executeWithBinds($this->queryDelete, [
            'profile_id' => $profileID,
            'locale'     => $locale,
        ]);
    }

    //------------------------------------------------------
    // Functions to bulk handle names belonging to specific profile.

    /**
     * CREATE collection of names. First clears existing names.
     * @param array <string, API_Name> $names
     * @param string $profileID
     */
    public function createAll(array $names, string $profileID): void
    {
        $this->deleteAll($profileID);

        foreach ($names as $locale => $nameObj)
        {
            $this->create($nameObj, $profileID, $locale);
        }
    }

    /**
     * READ all names belonging to profile.
     * @param string $profileID
     * @return array <string, API_Name>
     */
    public function readAll(string $profileID): array
    {
        $nameRawArray = $this->readAllBy('profile_id', $profileID, 'locale');
        $nameArray    = [];

        foreach ($nameRawArray as $nameObjArray)
        {
            $locale = $nameObjArray ['locale'];
            $name   = API_Name::newFromArray($nameObjArray);

            $nameArray [$locale] = $name;
        }

        return $nameArray;
    }

    /**
     * DELETE all names belonging to profile.
     * @param string $profileID
     */
    public function deleteAll(string $profileID): void
    {
        $this->deleteById($profileID);
    }
}
