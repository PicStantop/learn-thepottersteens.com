<?php

namespace App\Controllers;

use App\Libraries\CouponService;
use App\Libraries\PaystackService;
use App\Models\CourseModel;
use App\Models\PaymentModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class PaymentController extends BaseController
{
    public function validateCoupon(string $coursePublicToken)
    {
        $userId = (int) session()->get('user_id');
        if (! $userId) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Not authenticated']);
        }

        $course = (new CourseModel())->where('public_token', $coursePublicToken)->first();
        if (! $course || $course['status'] !== 'published') {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Course not found']);
        }

        $code = (string) $this->request->getPost('coupon_code');
        $res  = (new CouponService())->validate($code, (int) $course['id'], $userId, (int) $course['price_kobo']);

        if (! $res['ok']) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $res['error']]);
        }

        return $this->response->setJSON([
            'ok'            => true,
            'discount_kobo' => $res['discount_kobo'],
            'final_kobo'    => $res['final_kobo'],
        ]);
    }

    public function checkout(string $coursePublicToken)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;
        if (! $user) {
            return redirect()->to('/login?next=' . rawurlencode('/courses/' . $coursePublicToken));
        }

        $course = (new CourseModel())->where('public_token', $coursePublicToken)->first();
        if (! $course || $course['status'] !== 'published') {
            throw PageNotFoundException::forPageNotFound();
        }

        $couponCode = trim((string) $this->request->getPost('coupon_code')) ?: null;
        $res        = (new PaystackService())->initialize($user, $course, $couponCode);

        if (! $res['ok']) {
            return redirect()->to('/courses/' . $coursePublicToken)->with('error', $res['error']);
        }

        if (! empty($res['free_enrol'])) {
            return redirect()->to('/payments/receipt/' . $res['reference'])
                ->with('success', 'Enrolment confirmed via coupon!');
        }

        return redirect()->to($res['authorization_url']);
    }

    public function callback()
    {
        $reference = trim((string) ($this->request->getGet('reference') ?: $this->request->getGet('trxref')));
        if ($reference === '') {
            return redirect()->to('/dashboard')->with('error', 'Missing payment reference.');
        }

        // Callback ownership: payment must belong to the logged-in user
        $userId = (int) session()->get('user_id');
        if ($userId) {
            $payment = (new PaymentModel())->where('reference', $reference)->first();
            if ($payment && (int) $payment['user_id'] !== $userId) {
                return $this->response->setStatusCode(403)->setBody('Access denied.');
            }
        }

        $res = (new PaystackService())->fulfil($reference);

        return view('payments/callback', [
            'result'    => $res,
            'reference' => $reference,
        ]);
    }

    public function receipt(string $reference)
    {
        $userId  = (int) session()->get('user_id');
        $payment = (new PaymentModel())->where('reference', $reference)->first();
        if (! $payment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $isAdmin = in_array(session()->get('user_role'), ['admin', 'superadmin'], true);
        if ((int) $payment['user_id'] !== $userId && ! $isAdmin) {
            return $this->response->setStatusCode(403)->setBody('Access denied.');
        }

        $course = (new CourseModel())->find((int) $payment['course_id']);

        return view('payments/receipt', [
            'payment' => $payment,
            'course'  => $course,
        ]);
    }
}
