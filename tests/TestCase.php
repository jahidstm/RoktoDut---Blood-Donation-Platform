<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** The CREATE TABLE statement, so schema checks run on SQLite (CI) and MySQL (production). */
    protected function tableDefinition(string $table): string
    {
        return DB::getDriverName() === 'sqlite'
            ? DB::selectOne('select sql from sqlite_master where name = ?', [$table])->sql
            : DB::selectOne("show create table `{$table}`")->{'Create Table'};
    }
}
