<?php

namespace App\View;

use App\Support\PerformanceTrace;
use Illuminate\View\Engines\CompilerEngine;

class TracedBladeEngine extends CompilerEngine
{
    public function get($path, array $data = [])
    {
        return PerformanceTrace::measure('view.render', fn () => parent::get($path, $data));
    }
}
