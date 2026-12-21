<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;

/**
 * Penjana no. ahli berurutan mengikut organisasi.
 *
 * Setiap organisasi ada siri sendiri: PKPIM (P), ABIM (A), WADAH (W).
 * No ahli lama tidak di-stack; ia disimpan sebagai sejarah peralihan.
 */
class MemberNumber
{
    public static function prefixFor(Organization|string|null $organization): ?string
    {
        $slug = $organization instanceof Organization ? $organization->slug : $organization;

        return match ($slug) {
            'pkpim' => 'P',
            'abim' => 'A',
            'wadah' => 'W',
            default => null,
        };
    }

    /**
     * Nombor urutan seterusnya untuk siri prefix organisasi.
     *
     * Ambil kira high-water mark (nombor yang sudah ditempah di luar myWAP,
     * cth. Google Sheet) supaya pendaftaran tidak pernah guna semula nombor.
     */
    public static function nextSequence(?Organization $organization, string $prefix): int
    {
        $max = (int) User::withoutGlobalScope(OrganizationScope::class)
            ->where('member_no', 'like', $prefix.'%')
            ->max('member_no_sequence');

        $highWater = (int) ($organization?->member_no_high_water_mark ?? 0);

        return max($max, $highWater) + 1;
    }

    /**
     * @return array{member_no: string, sequence: int}|null
     */
    public static function allocate(Organization $organization): ?array
    {
        $prefix = self::prefixFor($organization);

        if (! $prefix) {
            return null;
        }

        $padding = $prefix === 'W' ? 4 : 5;
        $sequence = self::nextSequence($organization, $prefix);

        return [
            'member_no' => $prefix.str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT),
            'sequence' => $sequence,
        ];
    }
}
