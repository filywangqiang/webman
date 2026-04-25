<?php

return [
    'route_param' => 'clubId',
    'magic_model_prefix' => 'mg_',
    'bucket_size' => 1000,
    'database_prefix' => 'fitoneClub',
    'collection_pattern' => 'c{clubId}_{collection}',
    'system_database' => 'fitone',
    'split_club_db' => [
        '0-0' => 'service',
        '1-1500' => 'db_a',
        '1501-1700' => 'db_b',
        '1701-2200' => 'db_c',
        '2201-4000' => 'db_d',
        '1001001-1001200' => 'db_v1',
        '5001001-5900000' => 'independent',
    ],
];
