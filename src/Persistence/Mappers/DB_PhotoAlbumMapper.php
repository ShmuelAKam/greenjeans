<?php

namespace ShmuelAKam\Greenjeans\Persistence\Mappers;

use PDO;
use ShmuelAKam\Greenjeans\Api\API_PhotoAlbum;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Core\DB_BaseMapper;
use ShmuelAKam\Greenjeans\Persistence\Mappers\Data\DB_PhotoImageSizeMapMapper;

/**
 * DB_PhotoAlbumMapper
 * Handles persistence for the API_PhotoAlbum primary object. Stored in geni_photo_albums.
 * Delegates cover photo sizes to DB_PhotoImageSizeMapMapper.
 */
class DB_PhotoAlbumMapper extends DB_BaseMapper
{
    private DB_PhotoImageSizeMapMapper $sizeMapper;
    private DB_PhotoMapper             $photoMapper;
    private \PDOStatement $queryInsert;
    private \PDOStatement $querySelectIDs;
    private \PDOStatement $queryUpdate;

    public function __construct(PDO $pdo, int $run_id)
    {
        parent::__construct($pdo, $run_id, 'geni_photo_albums', 'album_id');

        $this->sizeMapper  = $this->getMapper(DB_PhotoImageSizeMapMapper::class);
        $this->photoMapper = $this->getMapper(DB_PhotoMapper::class);

        $sql = "INSERT INTO geni_photo_albums (
                    album_id, name, description, photos_count, url,
                    cover_sizes_id, run_id
                ) VALUES (
                    :id, :name, :desc, :count, :url,
                    :cover_id, :run_id
                )";

        $this->queryInsert = $pdo->prepare($sql);
        $this->queryInsert->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "SELECT cover_sizes_id FROM geni_photo_albums WHERE album_id = :album_id AND run_id = :run_id";

        $this->querySelectIDs = $pdo->prepare($sql);
        $this->querySelectIDs->bindValue(':run_id', $run_id, PDO::PARAM_INT);

        //----------------------------------------

        $sql = "UPDATE geni_photo_albums SET
                    name = :name, description = :desc, photos_count = :count,
                    url = :url, cover_sizes_id = :cover_id
                WHERE album_id = :id AND run_id = :run_id";

        $this->queryUpdate = $pdo->prepare($sql);
        $this->queryUpdate->bindValue(':run_id', $run_id, PDO::PARAM_INT);
    }

    //------------------------------------------------------

    /**
     * SAVE: Entry point for persistence.
     */
    public function save(API_PhotoAlbum $album, bool $fullSave = true): string
    {
        $this->runInTransaction(function () use ($album, $fullSave): void
        {
            if ($this->exists($album->getID()))
            {
                $this->update($album, $fullSave);
            }
            else
            {
                $this->create($album, $fullSave);
            }
        });

        return $album->getID();
    }

    /**
     * CREATE: Persist sub-objects first, then parent.
     * @param API_PhotoAlbum $album
     * @param bool           $fullSave  When true also saves PHOTOS to the DB.
     */
    protected function create(API_PhotoAlbum $album, bool $fullSave): void
    {
        $this->runInTransaction(function () use ($album, $fullSave): void
        {
            $coverPhoto = $album->getCoverPhoto();
            $coverId    = $coverPhoto ? $this->sizeMapper->create($coverPhoto) : null;

            $this->executeWithBinds($this->queryInsert, [
                'id'       => $album->getID(),
                'name'     => $album->getName(),
                'desc'     => $album->getDescription(),
                'count'    => $album->getPhotosCount(),
                'url'      => $album->getURL(),
                'cover_id' => $coverId
            ]);

            if ($fullSave)
            {
                $this->saveCollections($album);
            }
        });
    }

    /**
     * READ a photo-album, with or without the photos collections.
     * @param string  $albumID
     * @param bool    $fullRead   When true, also get photos from DB.
     * @param bool    $fullPhotos When true, get comments and tags on photos.
     * @return API_PhotoAlbum|NULL
     */
    public function read(string $albumID, bool $fullRead = false, bool $fullPhotos = false): ?API_PhotoAlbum
    {
        static $albumColumnMap = [
            'album_id' => 'id',
        ];

        $albumRow = parent::readArray($albumID);

        if ($albumRow === null)
        {
            return null;
        }

        $albumRow = $this->mapColumns($albumRow, $albumColumnMap);

        if (isset($albumRow ['cover_sizes_id']))
        {
            $albumRow ['cover_photo'] = $this->sizeMapper->readArray($albumRow ['cover_sizes_id']);
            unset($albumRow ['cover_sizes_id']);
        }

        if ($fullRead)
        {
            $expectedCount = (int) $albumRow['photos_count'];

            if ($expectedCount > 0)
            {
                $photoIDs = $this->getPhotoIDs($albumID);

                if (count($photoIDs) === $expectedCount)
                {
                    $albumRow['photos'] = $this->readAll($albumID, $fullPhotos, $photoIDs);
                }
            }
        }


        return API_PhotoAlbum::newFromArray($albumRow, true);
    }

    /**
     * UPDATE: Strict lifecycle for sub-objects.
     * @param API_PhotoAlbum $album
     * @param bool           $fullSave  When true also saves PHOTOS to the DB.
     */
    protected function update(API_PhotoAlbum $album, bool $fullSave): void
    {
        $this->runInTransaction(function () use ($album, $fullSave): void
        {
            $albumID = $album->getID();

            // 1. Wipe old sub-objects first
            $this->cleanupSubIDs($albumID);

            // 2. Create replacement cover size map
            $coverPhoto = $album->getCoverPhoto();
            $coverId    = $coverPhoto ? $this->sizeMapper->create($coverPhoto) : null;

            // 3. Update parent record
            $this->executeWithBinds($this->queryUpdate, [
                'name'     => $album->getName(),
                'desc'     => $album->getDescription(),
                'count'    => $album->getPhotosCount(),
                'url'      => $album->getURL(),
                'cover_id' => $coverId,
                'id'       => $albumID
            ]);

            if ($fullSave)
            {
                $this->saveCollections($album);
            }
        });
    }

    /**
     * DELETE: Remove parent and cleanup sub-objects.
     * @param string  $albumID
     * @param bool    $fullDelete  When true (default) also deleted the PHOTOS
     *                             from the DB.
     */
    public function delete(string $albumID, bool $fullDelete = true): void
    {
        $this->runInTransaction(function () use ($albumID, $fullDelete): void
        {
            $this->cleanupSubIDs($albumID);

            $this->deleteById($albumID);

            if ($fullDelete)
            {
                $this->deleteAll($albumID);
            }
        });
    }

    //------------------------------------------------------

    /**
     * Return IDs of all photos in album.
     * @param string $albumID
     * @return array<string>
     */
    public function getPhotoIDs(string $albumID): array
    {
        return $this->photoMapper->getPhotoIDs($albumID);
    }

    //------------------------------------------------------

    /**
     * Collection Delegation: Links photos to the album.
     * Only mutates or clears relational photos when the photos collection is
     * explicitly loaded.
     * @param API_PhotoAlbum $album
     */
    private function saveCollections(API_PhotoAlbum $album): void
    {
        if ($album->isLoaded('photos'))
        {
            // Create (first delete) records for all photos.

            $photos = $album->getPhotos()->getList();
            $this->createAll($photos, $album->getID());
        }
    }

    /**
     * Delete sub-object: cover size record
     * Pulls foreign key for the given album ID and deletes child.
     * @param string $albumID
     */
    private function cleanupSubIDs(string $albumID): void
    {
        $this->executeWithBinds($this->querySelectIDs, ['album_id' => $albumID]);
        $row = $this->querySelectIDs->fetch(PDO::FETCH_ASSOC);

        if (!$row)
        {
            return;
        }

        if ($row['cover_sizes_id'])
        {
            $this->sizeMapper->delete((int) $row['cover_sizes_id']);
        }
    }

    //------------------------------------------------------
    // Functions to bulk handle photos belonging to photo-album.

    /**
     * Save array of photos belonging to album.
     * @param array <\ShmuelAKam\Greenjeans\Api\API_Photo> $photos
     * @param string  $albumID
     */
    private function createAll(array $photos, string $albumID): void
    {
        $this->deleteAll($albumID);

        foreach ($photos as $photo)
        {
            $this->photoMapper->save($photo);
        }
    }

    /**
     * Read all photos belonging to album.
     * @param  string  $albumID
     * @param  bool    $fullPhotos  Read photo with all comments and tags.$this
     * @param  array <string> $photoIDs Optional array of photoIDs. When set are
     *                        used instead of getting list from album.
     * @return array <\ShmuelAKam\Greenjeans\Api\API_Photo> objects (or empty).
     */
    private function readAll(string $albumID, bool $fullPhotos, ?array $photoIDs = null): array
    {
        $photoIDs ??= $this->getPhotoIDs($albumID);
        $photoArray = [];

        foreach ($photoIDs as $photoID)
        {
            $photoArray[] = $this->photoMapper->read($photoID, $fullPhotos);
        }

        return $photoArray;
    }

    /**
     * Delete all photos belonging to album.
     * @param string $albumID
     */
    private function deleteAll(string $albumID): void
    {
        $photoIDs = $this->getPhotoIDs($albumID);

        foreach ($photoIDs as $photoID)
        {
            $this->photoMapper->delete($photoID);
        }
    }
}
