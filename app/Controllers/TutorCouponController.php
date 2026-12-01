<?php

namespace App\Controllers;

use App\Models\CouponModel;
use App\Models\CourseModel;
use App\Models\TutorEarningModel;
use Config\Database;

class TutorCouponController extends BaseController
{
    public function index()
    {
        $tutorId = (int) session()->get('user_id');
        $courses = (new CourseModel())
            ->where('tutor_id', $tutorId)
            ->orderBy('title', 'ASC')
            ->findAll();

        $db      = Database::connect();
        $coupons = $db->table('coupons cp')
            ->select('cp.*, c.title AS course_title')
            ->join('courses c', 'c.id = cp.course_id')
            ->where('cp.created_by', $tutorId)
            ->orderBy('cp.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return view('tutor/coupons', [
            'courses'   => $courses,
            'coupons'   => $coupons,
            'maxPct'    => config('Marketplace')->tutorCouponMaxDiscountPct,
            'reqExpiry' => config('Marketplace')->tutorCouponRequireExpiry,
        ]);
    }

    public function store()
    {
        $tutorId = (int) session()->get('user_id');
        $config  = config('Marketplace');

        $courseId = (int) $this->request->getPost('course_id');
        $course   = (new CourseModel())->where(['id' => $courseId, 'tutor_id' => $tutorId])->first();
        if (! $course) {
            return $this->response->setStatusCode(403)->setBody('You can only create coupons for your own courses.');
        }

        $code = strtoupper(trim((string) $this->request->getPost('code')));
        if ($code === '' || ! preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            return redirect()->back()->withInput()->with('error', 'Coupon code must be 3-40 alphanumeric characters.');
        }

        if ((new CouponModel())->where('code', $code)->first()) {
            return redirect()->back()->withInput()->with('error', 'Coupon code already exists.');
        }

        $type = (string) $this->request->getPost('discount_type');
        if (! in_array($type, ['percent', 'flat'], true)) {
            return redirect()->back()->withInput()->with('error', 'Invalid discount type.');
        }

        $valRaw = (int) $this->request->getPost('discount_value');
        if ($valRaw <= 0) {
            return redirect()->back()->withInput()->with('error', 'Discount value must be positive.');
        }

        $maxPct = $config->tutorCouponMaxDiscountPct;
        if ($type === 'percent') {
            if ($valRaw > $maxPct) {
                return redirect()->back()->withInput()->with('error', "Tutor coupon discount cannot exceed {$maxPct}%.");
            }
            $discountValue = $valRaw;
        } else {
            // Flat amount entered in Naira, stored in kobo
            $discountKobo = $valRaw * 100;
            $maxKobo      = (int) intdiv((int) $course['price_kobo'] * $maxPct, 100);
            if ((int) $course['price_kobo'] <= 0 || $discountKobo > $maxKobo) {
                return redirect()->back()->withInput()->with('error', "Flat discount cannot exceed {$maxPct}% of the course price.");
            }
            $discountValue = $discountKobo;
        }

        $expiresRaw = trim((string) $this->request->getPost('expires_at'));
        if ($config->tutorCouponRequireExpiry && $expiresRaw === '') {
            return redirect()->back()->withInput()->with('error', 'Expiry date is required for tutor coupons.');
        }
        $expiresAt = $expiresRaw !== '' ? date('Y-m-d 23:59:59', strtotime($expiresRaw)) : null;

        $maxUsesRaw = trim((string) $this->request->getPost('max_uses'));
        $maxUses    = $maxUsesRaw !== '' ? max(1, (int) $maxUsesRaw) : null;

        (new CouponModel())->insert([
            'code'           => $code,
            'course_id'      => $courseId,
            'created_by'     => $tutorId,
            'discount_type'  => $type,
            'discount_value' => $discountValue,
            'max_uses'       => $maxUses,
            'uses_count'     => 0,
            'expires_at'     => $expiresAt,
            'is_active'      => 1,
        ]);

        return redirect()->to('/tutor/coupons')->with('success', 'Coupon ' . $code . ' created.');
    }

    public function toggle(int $couponId)
    {
        $tutorId = (int) session()->get('user_id');
        $coupon  = (new CouponModel())->where(['id' => $couponId, 'created_by' => $tutorId])->first();
        if (! $coupon) {
            return $this->response->setStatusCode(403)->setBody('Coupon not found or not owned by you.');
        }

        (new CouponModel())->update($couponId, ['is_active' => (int) $coupon['is_active'] === 1 ? 0 : 1]);
        return redirect()->to('/tutor/coupons')->with('success', 'Coupon status updated.');
    }

    /**
     * Tutor earnings page: held/payable/paid totals and ledger rows (no bank details).
     */
    public function earnings()
    {
        $tutorId = (int) session()->get('user_id');
        $db      = Database::connect();

        $rows = $db->table('tutor_earnings te')
            ->select('te.*, c.title AS course_title, p.reference AS payment_reference')
            ->join('courses c', 'c.id = te.course_id')
            ->join('payments p', 'p.id = te.payment_id')
            ->where('te.tutor_id', $tutorId)
            ->orderBy('te.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $totals = ['held' => 0, 'payable' => 0, 'paid' => 0];
        foreach ($rows as $r) {
            if (isset($totals[$r['status']])) {
                $totals[$r['status']] += (int) $r['net_kobo'];
            }
        }

        return view('tutor/earnings', [
            'rows'   => $rows,
            'totals' => $totals,
        ]);
    }
}
