<?php

namespace App\Filters;

use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        if ($user === null) {
            session()->setFlashdata('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman ini.');

            // Full redirect prevents swapping the auth shell inside #app-main on expired sessions.
            if ($request->hasHeader('HX-Request')) {
                return service('response')
                    ->setStatusCode(200)
                    ->setHeader('HX-Redirect', site_url('login'));
            }

            return redirect()->to('/login');
        }

        if (! empty($user['must_change_password'])) {
            $path = $request instanceof IncomingRequest
                ? trim($request->getPath(), '/')
                : trim((string) $request->getUri()->getPath(), '/');
            if (str_starts_with($path, 'index.php/')) {
                $path = substr($path, strlen('index.php/'));
            }
            $allowedPaths = ['ganti-password', 'logout'];
            if (! in_array($path, $allowedPaths, true)) {
                session()->setFlashdata('error', 'Silakan ganti kata sandi sementara Anda terlebih dahulu sebelum menggunakan portal.');

                if ($request->hasHeader('HX-Request')) {
                    return service('response')
                        ->setStatusCode(200)
                        ->setHeader('HX-Redirect', site_url('ganti-password'));
                }

                return redirect()->to('/ganti-password');
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
