<?php

namespace ShmuelAKam\Greenjeans\Persistence\Mappers;

use PDO;
use ShmuelAKam\Greenjeans\Api\API_Union;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_BaseMapper;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_LinkTableMapper;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Data\DB_EventMapper;

/**
 * DB_UnionMapper
 * Handles persistence for the API_Union object.
 * Delegates marriage and divorce events to DB_EventMapper.
 * Manages collections of partners and consolidated children via Link Tables.
 */
class DB_UnionMapper extends DB_BaseMapper
{
    private DB_EventMapper     $eventMapper;
    private DB_LinkTableMapper $linkMapper;
    private \PDOStatement $queryInsert;
    private \PDOStatement $querySelectIDs;
    private \PDOStatement $queryUpdate;
    private \PDOStatement $queryInsertChildren;

    //------------------------------------------------------

    public function __construct(PDO $pdo, int $run_id)
    {
        parent::__construct($pdo, $run_id, 'geni_unions', 'union_id');

        $this->eventMapper = $this->getMapper(DB_EventMapper::class);
        $this->linkMapper  = $this->getMapper(DB_LinkTableMapper::class);

        //----------------------------------------

        $sql = "INSERT INTO geni_unions (union_id, status, marriage_id, divorce_id, run_id)
                    VALUES (:id, :status, :marriage_id, :divorce_id, :run_id)";

        $this->queryInsert = $pdo->prepare($sql);
        $this->queryInsert->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "SELECT marriage_id, divorce_id FROM geni_unions WHERE union_id = :union_id
                    AND run_id = :run_id";

        $this->querySelectIDs = $pdo->prepare($sql);
        $this->querySelectIDs->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "UPDATE geni_unions SET
                    status = :status, marriage_id = :marriage_id, divorce_id = :divorce_id
                WHERE union_id = :id AND run_id = :run_id";

        $this->queryUpdate = $pdo->prepare($sql);
        $this->queryUpdate->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "INSERT INTO geni_union_children (union_id, profile_id, child_type, run_id)
                    VALUES (:union_id, :profile_id, :type, :run_id)";

        $this->queryInsertChildren = $pdo->prepare($sql);
        $this->queryInsertChildren->bindValue(':run_id', $run_id, PDO::PARAM_INT);
    }

    //------------------------------------------------------

    /**
     * SAVE: Entry point for persistence.
     * @param API_Union $union
     * @return string Union-ID.
     */
    public function save(API_Union $union): string
    {
        return $this->runInTransaction(function () use ($union): string
        {
            if ($this->exists($union->getID()))
            {
                $this->update($union);
            }
            else
            {
                $this->create($union);
            }

            return $union->getID();
        });
    }

    /**
     * CREATE: Persist event sub-objects first, then the parent union.
     * @param API_Union $union
     */
    protected function create(API_Union $union): void
    {
        $this->runInTransaction(function () use ($union): void
        {
            $unionID = $union->getID();

            $marriageId = $union->getMarriage() ? $this->eventMapper->create($union->getMarriage(), $unionID) : null;
            $divorceId  = $union->getDivorce() ? $this->eventMapper->create($union->getDivorce(), $unionID) : null;

            $this->executeWithBinds($this->queryInsert, [
                'id'          => $unionID,
                'status'      => $union->getStatus(),
                'marriage_id' => $marriageId,
                'divorce_id'  => $divorceId
            ]);

            $this->saveCollections($union);
        });
    }

    /**
     * READ union from DB.
     * @param string $unionID
     * @return API_Union|NULL
     */
    public function read(string $unionID): ?API_Union
    {
        static $unionColumnMap = [
            'union_id' => 'id',
        ];

        $unionRow = $this->readArray($unionID);

        if ($unionRow === null)
        {
            return null;
        }

        $unionRow = $this->mapColumns($unionRow, $unionColumnMap);

        if (!$unionRow)
        {
            return null;
        }

        if (isset($unionRow ['marriage_id']))
        {
            $unionRow ['marriage'] = $this->eventMapper->readArray($unionRow ['marriage_id']);
            unset($unionRow ['marriage_id']);
        }

        if (isset($unionRow ['divorce_id']))
        {
            $unionRow ['divorce'] = $this->eventMapper->readArray($unionRow ['divorce_id']);
            unset($unionRow ['divorce_id']);
        }

        $collections = $this->readCollections($unionID);

        $fullRow = array_merge($unionRow, $collections);

        return API_Union::newFromArray($fullRow);
    }

    /**
     * UPDATE: Follows fetch-old / create-new / update-parent / delete-old pattern.
     * @param API_Union $union
     */
    protected function update(API_Union $union): void
    {
        $this->runInTransaction(function () use ($union): void
        {
            $unionID = $union->getID();

            $this->executeWithBinds($this->querySelectIDs, ['union_id' => $unionID]);

            $old = $this->querySelectIDs->fetch(PDO::FETCH_ASSOC);

            $marriageId = $union->getMarriage() ? $this->eventMapper->create($union->getMarriage(), $unionID) : null;
            $divorceId  = $union->getDivorce() ? $this->eventMapper->create($union->getDivorce(), $unionID) : null;

            $this->executeWithBinds($this->queryUpdate, [
                'status'      => $union->getStatus(),
                'marriage_id' => $marriageId,
                'divorce_id'  => $divorceId,
                'id'          => $unionID
            ]);

            $this->saveCollections($union);

            // Delete old event objects.

            if (isset($old['marriage_id']))
            {
                $this->eventMapper->delete((int) $old['marriage_id']);
            }

            if (isset($old['divorce_id']))
            {
                $this->eventMapper->delete((int) $old['divorce_id']);
            }
        });
    }

    /**
     * DELETE: Removes parent and cleans up event sub-objects.
     * @param string $unionID
     */
    public function delete(string $unionID): void
    {
        $this->runInTransaction(function () use ($unionID): void
        {
            $this->executeWithBinds($this->querySelectIDs, ['union_id' => $unionID]);

            $row = $this->querySelectIDs->fetch(PDO::FETCH_ASSOC);

            if (!$row)
            {
                // Union was already deleted.
                return;
            }

            $this->deleteById($unionID);

            if (isset($row['marriage_id']))
            {
                $this->eventMapper->delete((int) $row['marriage_id']);
            }

            if (isset($row['divorce_id']))
            {
                $this->eventMapper->delete((int) $row['divorce_id']);
            }

            $this->deleteCollections($unionID);
        });
    }

    //------------------------------------------------------

    /**
     * Collection Delegation: Partners and consolidated Children using child_type indicator.
     */
    private function saveCollections(API_Union $union): void
    {
        $unionID = $union->getID();

        // 1. Partners
        $this->linkMapper->save('geni_union_partners', 'union_id', $unionID, 'profile_id', $union->getPartners(), true);

        // 2. Children
        $this->linkMapper->clear('geni_union_children', 'union_id', $unionID);

        foreach ($union->getChildren() as $childId)
        {
            $this->executeWithBinds($this->queryInsertChildren, [
                'union_id'   => $unionID,
                'profile_id' => $childId,
                'type'       => 'biological'
            ]);
        }

        foreach ($union->getAdoptedChildren() as $childId)
        {
            $this->executeWithBinds($this->queryInsertChildren, [
                'union_id'   => $unionID,
                'profile_id' => $childId,
                'type'       => 'adopted'
            ]);
        }

        foreach ($union->getFosterChildren() as $childId)
        {
            $this->executeWithBinds($this->queryInsertChildren, [
                'union_id'   => $unionID,
                'profile_id' => $childId,
                'type'       => 'foster'
            ]);
        }
    }

    /**
     * Delete collections.
     * The three categories of children are all in the geni_union_children table.
     * @param string $unionID
     */
    private function deleteCollections(string $unionID): void
    {
        $this->linkMapper->clear('geni_union_partners', 'union_id', $unionID);
        $this->linkMapper->clear('geni_union_children', 'union_id', $unionID);
    }

    /**
     * Read collections.
     * Sort the three categories of children into separate arrays.
     * @param string $unionID
     * @return array<string, array <string>|array <string, string>>
     */
    private function readCollections(string $unionID): array
    {
        /**
         * @var array<string, array <string>|array <string, string>> $collections
         */
        $collections = [];

        // 1. Partners
        /** array <string> */
        $collections ['partners'] = $this->linkMapper->readCol('geni_union_partners', 'union_id', $unionID, 'profile_id');

        // 2. Children

        /** @var array <array <string, string>> $allChildren */
        $allChildren = $this->linkMapper->readRow('geni_union_children', 'union_id', $unionID);

        if ($allChildren)
        {
            $childrenBiological = [];
            $childrenAdopted    = [];
            $childrenFoster     = [];

            // If single row returned wrap it in array, or iterate if multi-row array.

            $rows = isset($allChildren[0]) ? $allChildren : [ $allChildren ];

            foreach ($rows as $childRow)
            {
                if (!isset($childRow['child_type']))
                {
                    continue;
                }

                switch ($childRow['child_type'])
                {
                    case 'biological': $childrenBiological[] = $childRow['profile_id'];
                        break;

                    case 'adopted':    $childrenAdopted[] = $childRow['profile_id'];
                        break;

                    case 'foster':     $childrenFoster[] = $childRow['profile_id'];
                        break;
                }
            }

            if (count($childrenBiological) > 0)
            {
                $collections ['children'] = $childrenBiological;
            }

            if (count($childrenAdopted) > 0)
            {
                $collections ['adopted_children'] = $childrenAdopted;
            }

            if (count($childrenFoster) > 0)
            {
                $collections ['foster_children'] = $childrenFoster;
            }
        }

        return $collections;
    }
}
