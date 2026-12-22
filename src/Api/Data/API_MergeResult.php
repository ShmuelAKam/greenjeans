<?php

namespace ShmuelAKam\Greenjeans\Api\Data;

enum API_MergeResult
{
    case Success;   // Profiles merged.
    case Request;   // A merge request was created. No merge.
    case Failed;    // Merge failed for some reason.
}
