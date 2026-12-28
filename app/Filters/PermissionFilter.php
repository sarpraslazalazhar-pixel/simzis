<?php

namespace App\Filters;

use App\Libraries\AuditService;
use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        if ($user === null) {
            session()->setFlashdata('error', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
            if ($request->hasHeader('HX-Request')) {
                return service('response')
                    ->setStatusCode(200)
                    ->setHeader('HX-Redirect', site_url('login'));
            }

            return redirect()->to('/login');
        }

        if (! empty($user['must_change_password'])) {
            if ($request->hasHeader('HX-Request')) {
                return service('response')
                    ->setStatusCode(200)
                    ->setHeader('HX-Redirect', site_url('ganti-password'));
            }

            return redirect()->to('/ganti-password')
                ->with('error', 'Silakan ganti kata sandi sementara Anda terlebih dahulu.');
        }

        if (empty($arguments)) {
            return null;
        }

        if ($auth->hasAnyPermission($arguments)) {
            return null;
        }

        $path = $request instanceof IncomingRequest
            ? trim($request->getPath(), '/')
            : trim((string) $request->getUri()->getPath(), '/');

        (new AuditService())->log(
            'ACCESS_DENIED',
            'ROUTE',
            '/' . ltrim($path, '/'),
            'DENIED',
            'Izin tidak mencukupi: ' . implode('|', $arguments),
            ['required' => $arguments],
            $user
        );

        return response()
            ->setStatusCode(403)
            ->setBody(view('errors/html/error_403', [
                'message' => 'Anda tidak memiliki hak akses untuk membuka halaman atau menjalankan tindakan ini.',
            ]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
