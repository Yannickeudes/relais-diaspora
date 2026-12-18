<?php

require_once __DIR__.'/Helpers.php';
require_once __DIR__.'/Helpers2.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(TestCase::class)->in('Unit');
