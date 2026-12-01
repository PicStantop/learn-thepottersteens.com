<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Requires an authenticated user with verified email and tutor_status = 'approved'.
 */
class TutorFilter implements FilterInterface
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

        if ($session->get('tutor_status') !== 'approved') {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Approved tutor access required.']);
            }
            return service('response')->setStatusCode(403)->setBody('Access denied: approved tutor account required.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
