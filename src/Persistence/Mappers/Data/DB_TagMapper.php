<?php

namespace ShmuelAKam\Greenjeans\Persistence\Mappers\Data;

use PDO;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_BaseMapper;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_LinkTableMapper;

/**
 * DB_TagMapper.
 * Handles persistence for Media Tags (linking profiles to docs/photos/videos).
 * Stored in geni_media_tags
 *
 * There is NO API_Tag type, because it is a simple array (of profile-IDs). But
 * it does have a mapper, because this tags are used by three object types.
 * Having a mapper prevents duplicate code. Each of the functions is just a
 * direct call to the DB_LinkTableMapper.
 */
class DB_TagMapper extends DB_BaseMapper
{
    private DB_LinkTableMapper $linkMapper;

    public function __construct(PDO $pdo, int $run_id)
    {
        parent::__construct($pdo, $run_id, 'geni_media_tags', 'owner_id');

        $this->linkMapper = $this->getMapper(DB_LinkTableMapper::class);
    }

    /**
     * CREATE a single tag.
     */
    public function save(string $profileID, string $ownerID): void
    {
        $tagArray = [ $profileID => true];
        $this->linkMapper->save('geni_media_tags', 'owner_id', $ownerID, 'profile_id', $tagArray, false);
    }

    /**
     * DELETE a single tag.
     */
    public function delete(string $profileID, string $ownerID): void
    {
        $this->linkMapper->clearRow(
            'geni_media_tags',
            'owner_id',
            $ownerID,
            'profile_id',
            $profileID,
            false,
        );
    }

    //------------------------------------------------------
    // Functions to bulk handle comments belonging to specific object.

    /**
     * CREATE set of tags for a specific media object.
     * @param array<int, string>|array<string, TRUE>  $tags can be either array of 'profile IDs' or look-up array,
     *                     in which the profile IDs are the keys, with a TRUE value.
     * @param string $ownerID
     */
    public function createAll(array $tags, string $ownerID): void
    {
        $clearTable = $this->tableHasRows('geni_media_tags', 'owner_id', $ownerID);

        /**
         * @var array <int, string>|array<string, TRUE> $profileIds
         */
        $profileIds = array_is_list($tags) ? $tags : array_keys($tags);

        $this->linkMapper->save('geni_media_tags', 'owner_id', $ownerID, 'profile_id', $profileIds, $clearTable);
    }

    /**
     * READ all tags for a specific media object.
     * @return array <string> column values
     */
    public function readAll(string $ownerID): array
    {
        return $this->linkMapper->readCol('geni_media_tags', 'owner_id', $ownerID, 'profile_id');
    }

    /**
     * DELETE all tags belonging to a media object.
     */
    public function deleteAll(string $ownerID): void
    {
        $this->deleteBy('owner_id', $ownerID);
    }

    //------------------------------------------------------

    /**
     * READ all tags for a specific PROFILE.
     * @param string $taggedProfile Profile-ID person we are looking for.
     * @return array <string> IDs of ALL objects (of all media types) that the
     *                        person is tagged in. Each ID also identifies the
     *                        specific object type, with the object type in the
     *                        ID: profile-ID, document-ID...
     */
    public function readByProfile(string $taggedProfile): array
    {
        return $this->linkMapper->readCol('geni_media_tags', 'profile_id', $taggedProfile, 'owner_id');
    }
}
