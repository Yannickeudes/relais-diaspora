<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('payments:expire-disputes')->hourly();
Schedule::command('queue:prune-batches')->daily();
Schedule::command('queue:flush')->daily();
