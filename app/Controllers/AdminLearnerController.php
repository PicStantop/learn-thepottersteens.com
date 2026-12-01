<?php

namespace App\Controllers;

use App\Models\CouponModel;
use App\Models\UserModel;

class AdminLearnerController extends BaseController
{
    public function index()
    {
        $q     = trim((string) $this->request->getGet('q'));
        $model = new UserModel();
        $model->where('role', 'learner');

        if ($q !== '') {
            $model->groupStart()
                ->like('full_name', $q)
                ->orLike('email', $q)
                ->groupEnd();
        }

        $learners = $model->orderBy('id', 'DESC')->findAll(100);

        return view('admin/learners', [
            'learners' => $learners,
            'q'        => $q,
        ]);
    }

    public function toggleActive(int $userId)
    {
        $user = (new UserModel())->find($userId);
        if (! $user || in_array($user['role'], ['admin', 'superadmin'], true)) {
            return redirect()->back()->with('error', 'Cannot modify this account.');
        }

        $newState = (int) $user['is_active'] === 1 ? 0 : 1;
        (new UserModel())->update($userId, ['is_active' => $newState]);

        return redirect()->to('/admin/learners')->with('success', $newState === 1 ? 'Account activated.' : 'Account deactivated.');
    }

    public function coupons()
    {
        $coupons = (new CouponModel())->orderBy('created_at', 'DESC')->findAll(100);
        return view('admin/coupons', ['coupons' => $coupons]);
    }

    public function storeCoupon()
    {
        $code = strtoupper(trim((string) $this->request->getPost('code')));
        if ($code === '' || ! preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            return redirect()->back()->withInput()->with('error', 'Invalid coupon code.');
        }
        if ((new CouponModel())->where('code', $code)->first()) {
            return redirect()->back()->withInput()->with('error', 'Coupon code already exists.');
        }

        $type = (string) $this->request->getPost('discount_type');
        if (! in_array($type, ['percent', 'flat'], true)) {
            return redirect()->back()->withInput()->with('error', 'Invalid discount type.');
        }

        $val = (int) $this->request->getPost('discount_value');
        if ($val <= 0) {
            return redirect()->back()->withInput()->with('error', 'Discount value must be positive.');
        }
        if ($type === 'percent' && $val > 100) {
            $val = 100;
        }
        if ($type === 'flat') {
            // Entered in Naira, stored in kobo
            $val = $val * 100;
        }

        $expiresRaw = trim((string) $this->request->getPost('expires_at'));
        $expiresAt  = $expiresRaw !== '' ? date('Y-m-d 23:59:59', strtotime($expiresRaw)) : null;
        $maxUsesRaw = trim((string) $this->request->getPost('max_uses'));
        $maxUses    = $maxUsesRaw !== '' ? max(1, (int) $maxUsesRaw) : null;

        (new CouponModel())->insert([
            'code'           => $code,
            'course_id'      => null,
            'created_by'     => (int) session()->get('user_id'),
            'discount_type'  => $type,
            'discount_value' => $val,
            'max_uses'       => $maxUses,
            'uses_count'     => 0,
            'expires_at'     => $expiresAt,
            'is_active'      => 1,
        ]);

        return redirect()->to('/admin/coupons')->with('success', 'Platform coupon ' . $code . ' created.');
    }

    public function toggleCoupon(int $couponId)
    {
        $coupon = (new CouponModel())->find($couponId);
        if (! $coupon) {
            return redirect()->back()->with('error', 'Coupon not found.');
        }
        (new CouponModel())->update($couponId, ['is_active' => (int) $coupon['is_active'] === 1 ? 0 : 1]);
        return redirect()->to('/admin/coupons')->with('success', 'Coupon status updated.');
    }
}
