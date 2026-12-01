<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Per-route rate limiter using CI4 Throttler.
 * Keys on user_id when logged in, or client IP (+ email if posted) otherwise.
 */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return null;
        }

        $bucket  = $arguments[0] ?? 'default';
        $max     = (int) ($arguments[1] ?? 5);
        $seconds = (int) ($arguments[2] ?? 60);

        $userId = session()->get('user_id');
        if ($userId) {
            $ident = 'user:' . (int) $userId;
        } else {
            $ip    = (string) $request->getIPAddress();
            $email = strtolower(trim((string) $request->getPost('email')));
            $ident = $email !== '' ? ($ip . '|' . $email) : $ip;
        }

        $throttler = Services::throttler();
        $key       = 'throttle_' . $bucket . '_' . md5($ident);

        if ($throttler->check($key, $max, $seconds) === false) {
            if ($request->isAJAX()) {
                return Services::response()
                    ->setStatusCode(429)
                    ->setJSON(['ok' => false, 'error' => 'Too many attempts. Please wait and try again.']);
            }

            return Services::response()
                ->setStatusCode(429)
                ->setBody('Too many attempts. Please wait ' . $seconds . ' seconds and try again.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
