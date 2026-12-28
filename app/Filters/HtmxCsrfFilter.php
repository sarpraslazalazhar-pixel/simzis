<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class HtmxCsrfFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (is_cli() && ENVIRONMENT !== 'testing') {
            return null;
        }

        // Keep HTMX headers and persistent forms aligned when CI4 rotates session CSRF tokens.
        $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        return null;
    }
}
