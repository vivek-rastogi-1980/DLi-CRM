<?php

use App\Console\Commands\CleanUpImports;
use Illuminate\Support\Facades\Schedule;

Schedule::command(CleanUpImports::class)->hourly();
