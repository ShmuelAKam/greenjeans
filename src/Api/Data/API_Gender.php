<?php

namespace ShmuelAKam\Greenjeans\Api\Data;

/**
 * The string values in this enum match those returned by the Geni Server.
 * This makes conversions back and forth much easier.
 */
enum API_Gender: string
{
    case Male    = 'male';
    case Female  = 'female';
    case Unknown = 'unknown';
}
