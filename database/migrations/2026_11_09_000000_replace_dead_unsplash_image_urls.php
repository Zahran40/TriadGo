<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data fix: some seeded Unsplash image URLs now return 404 (broken images in the catalog
 * and profile avatars). Replace them with working images. Only rows that still contain the
 * exact dead URL are updated, so images that users changed themselves are never touched.
 */
return new class extends Migration
{
    private const BASE = 'https://images.unsplash.com/photo-';
    private const PRODUCT_SUFFIX = '?w=800&h=600&fit=crop&crop=center';
    private const AVATAR_SUFFIX = '?w=150&h=150&fit=crop&crop=face';

    /** product_name => [dead photo id, replacement photo id] */
    private const PRODUCTS = [
        'Handwoven Batik Fabric' => ['1594736797933-d0cc3d0d5368', '1528459105426-b9548367069b'],
        'Indonesian Clove Spice' => ['1596040033229-a1a03c0de8f3', '1509358271058-acd22cc93898'],
        'Bamboo Textiles'        => ['1552346989-e069318e20a1', '1558769132-cb1aea458c5e'],
        'Thai Spices Mix'        => ['1596040033229-a1a03c0de8f3', '1532336414038-cf19250c5757'],
        'Vietnamese Textiles'    => ['1552346989-e069318e20a1', '1584184924103-e310d9dc82fc'],
        'Vietnamese Cashew Nuts' => ['1508061253366-f7da158b6d96', '1600189020840-e9918c25269d'],
    ];

    /** user name => [dead photo id, replacement photo id] */
    private const USERS = [
        'Maria Santos Cruz'   => ['1494790108755-2616b9c4d3c1', '1438761681033-6461ffad8d80'],
        'Fatimah Binti Ahmad' => ['1494790108755-2616b9c4d3c1', '1544005313-94ddf0286df2'],
        'Dewi Kusuma Sari'    => ['1494790108755-2616b9c4d3c1', '1438761681033-6461ffad8d80'],
    ];

    public function up(): void
    {
        $this->swap(fn (array $pair) => $pair);
    }

    public function down(): void
    {
        // Restores the original (dead) URLs, only for rows that still hold the replacement.
        $this->swap(fn (array $pair) => [$pair[1], $pair[0]]);
    }

    private function swap(callable $direction): void
    {
        foreach (self::PRODUCTS as $name => $pair) {
            [$from, $to] = $direction($pair);
            DB::table('products')
                ->where('product_name', $name)
                ->where('product_image', self::BASE . $from . self::PRODUCT_SUFFIX)
                ->update(['product_image' => self::BASE . $to . self::PRODUCT_SUFFIX]);
        }

        foreach (self::USERS as $name => $pair) {
            [$from, $to] = $direction($pair);
            DB::table('users')
                ->where('name', $name)
                ->where('profile_picture', self::BASE . $from . self::AVATAR_SUFFIX)
                ->update(['profile_picture' => self::BASE . $to . self::AVATAR_SUFFIX]);
        }
    }
};
