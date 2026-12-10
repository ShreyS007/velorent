<?php
/**
 * Example Supabase PostgreSQL configuration for VeloRent.
 * Copy to config/database.local.php and set your Supabase Database Password.
 *
 * Find your Session Pooler host & reset your password in Supabase Dashboard:
 *   Project Settings -> Database -> Connect -> Session Pooler (IPv4)
 */

return [
    'host'    => 'aws-0-ap-south-1.pooler.supabase.com',
    'port'    => '5432',
    'dbname'  => 'postgres',
    'user'    => 'postgres.qwesbgfnpahqhoutpmbr',
    'pass'    => 'REPLACE_WITH_YOUR_SUPABASE_DB_PASSWORD',
    'schema'  => 'velorent',
    'sslmode' => 'require',
];
