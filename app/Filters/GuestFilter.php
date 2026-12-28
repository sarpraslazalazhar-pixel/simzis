<?php

namespace App\Filters;

use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class GuestFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new AuthService();
        if ($auth->currentUser() !== null) {
            if ($request->hasHeader('HX-Request')) {
                return service('response')
                    ->setStatusCode(200)
                    ->setHeader('HX-Redirect', site_url('beranda'));
            }

            return redirect()->to('/beranda');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
