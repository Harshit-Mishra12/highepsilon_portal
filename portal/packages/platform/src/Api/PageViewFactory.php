<?php

namespace HighEpsilon\Platform\Api;

use Illuminate\Http\Response;
use Illuminate\View\Factory;
use Illuminate\View\View;

/**
 * On API requests a page is only a name plus data for the client to render, so a view handed to an HTTP
 * response is not rendered on the backend. Every other render (emails, PDFs, partials) still runs normally.
 */
class PageViewFactory extends Factory
{
    protected function viewInstance($view, $path, $data)
    {
        return new class($this, $this->getEngineFromPath($path), $view, $path, $data) extends View
        {
            public function render(?callable $callback = null)
            {
                $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class'] ?? null;

                return $caller === Response::class ? '' : parent::render($callback);
            }
        };
    }
}
