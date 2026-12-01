<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Requires an authenticated user with verified email and role 'admin' or 'superadmin'.
 */
class AdminFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        if (! $session->get('user_id')) {
            return redirect()->to('/login');
        }

        if (! $session->get('email_verified')) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Verified email required.']);
            }
            return service('response')->setStatusCode(403)->setBody('Access denied: verified email required.');
        }

        if (! in_array($session->get('user_role'), ['admin', 'superadmin'], true)) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Admin access required.']);
            }
            return service('response')->setStatusCode(403)->setBody('Access denied: admin privileges required.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
