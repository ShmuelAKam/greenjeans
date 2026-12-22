<?php

namespace ShmuelAKam\Greenjeans\Api\Data;

enum API_ProfileSource: string
{
    case Add_API     = 'add';
    case Update_API  = 'update';
    case ServerReply = 'server';
    case DB_Layer    = 'db';
    case Test_Call   = 'test';
}
