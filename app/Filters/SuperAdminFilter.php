<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Requires an authenticated user with verified email and role 'superadmin'.
 */
class SuperAdminFilter implements FilterInterface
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

        if ($session->get('user_role') !== 'superadmin') {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Superadmin access required.']);
            }
            return service('response')->setStatusCode(403)->setBody('Access denied: superadmin privileges required.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
