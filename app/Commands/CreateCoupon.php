<?php

namespace App\Commands;

use App\Models\CouponModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class CreateCoupon extends BaseCommand
{
    protected $group       = 'Marketplace';
    protected $name        = 'coupon:create';
    protected $description = 'Create a platform-wide coupon (flat value in kobo, or percent 1-100).';
    protected $usage       = 'coupon:create <code> <flat|percent> <value> [--max-uses=50] [--expires=2026-12-31]';

    public function run(array $params)
    {
        $code  = strtoupper(trim((string) ($params[0] ?? '')));
        $type  = strtolower(trim((string) ($params[1] ?? 'flat')));
        $value = (int) ($params[2] ?? 0);

        if ($code === '' || ! in_array($type, ['flat', 'percent'], true) || $value <= 0) {
            CLI::error('Usage: php spark coupon:create CODE flat|percent VALUE [--max-uses=N] [--expires=YYYY-MM-DD]');
            return;
        }
        if ($type === 'percent' && $value > 100) {
            CLI::error('Percent discount cannot exceed 100.');
            return;
        }

        $maxUses = CLI::getOption('max-uses');
        $expires = CLI::getOption('expires');

        $coupons = new CouponModel();
        if ($coupons->where('code', $code)->first()) {
            CLI::error("Coupon {$code} already exists.");
            return;
        }

        $id = $coupons->insert([
            'code'           => $code,
            'course_id'      => null,
            'created_by'     => null,
            'discount_type'  => $type,
            'discount_value' => $value,
            'max_uses'       => $maxUses !== null ? max(1, (int) $maxUses) : null,
            'expires_at'     => $expires !== null ? (string) $expires . ' 23:59:59' : null,
            'is_active'      => 1,
            'note'           => 'Created via CLI',
        ]);

        CLI::write("Created platform coupon #{$id}: {$code} ({$type} {$value}).", 'green');
    }
}
