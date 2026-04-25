<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Tourist Spot categories
            ['id' => 1,  'name' => 'Beach',         'description' => 'Beautiful beaches and coastal areas',       'type' => 'tourist_spot'],
            ['id' => 2,  'name' => 'Mountain',       'description' => 'Mountain trails and viewpoints',            'type' => 'tourist_spot'],
            ['id' => 3,  'name' => 'Historical',     'description' => 'Historical landmarks and monuments',        'type' => 'tourist_spot'],
            ['id' => 4,  'name' => 'Cultural',       'description' => 'Cultural sites and museums',                'type' => 'tourist_spot'],
            ['id' => 5,  'name' => 'Religious',      'description' => 'Churches and religious sites',              'type' => 'tourist_spot'],
            ['id' => 6,  'name' => 'Nature & Parks', 'description' => 'Parks and natural attractions',             'type' => 'tourist_spot'],
            ['id' => 7,  'name' => 'Waterfalls',     'description' => 'Waterfalls and cascades',                   'type' => 'tourist_spot'],
            ['id' => 8,  'name' => 'Adventure',      'description' => 'Adventure activities and extreme sports',   'type' => 'tourist_spot'],
            ['id' => 9,  'name' => 'Viewpoint',      'description' => 'Scenic viewpoints and overlooks',           'type' => 'tourist_spot'],
            ['id' => 10, 'name' => 'Lakes & Rivers', 'description' => 'Lakes, rivers, and water bodies',           'type' => 'tourist_spot'],
            ['id' => 11, 'name' => 'Caves',          'description' => 'Caves and underground attractions',         'type' => 'tourist_spot'],
            ['id' => 12, 'name' => 'Gardens',        'description' => 'Botanical gardens and flower parks',        'type' => 'tourist_spot'],
            ['id' => 13, 'name' => 'Wildlife',       'description' => 'Zoos, wildlife sanctuaries, and animal parks', 'type' => 'tourist_spot'],
            ['id' => 14, 'name' => 'Recreation',     'description' => 'Sports and recreational facilities',        'type' => 'tourist_spot'],
            ['id' => 15, 'name' => 'Entertainment',  'description' => 'Entertainment venues and theme parks',      'type' => 'tourist_spot'],
            ['id' => 16, 'name' => 'Island',         'description' => 'Islands and island hopping destinations',   'type' => 'tourist_spot'],
            ['id' => 17, 'name' => 'Hot Springs',    'description' => 'Hot springs and thermal baths',             'type' => 'tourist_spot'],
            ['id' => 18, 'name' => 'Heritage Site',  'description' => 'UNESCO and heritage sites',                 'type' => 'tourist_spot'],

            // Product categories
            ['id' => 19, 'name' => 'Souvenir',       'description' => 'Local souvenirs and crafts',                'type' => 'product'],
            ['id' => 20, 'name' => 'Local Food',     'description' => 'Local food products and delicacies',        'type' => 'product'],
            ['id' => 21, 'name' => 'Handicraft',     'description' => 'Handmade products and crafts',              'type' => 'product'],
            ['id' => 22, 'name' => 'Fresh Produce',  'description' => 'Fresh fruits, vegetables and seafood',      'type' => 'product'],

            // Service categories
            ['id' => 23, 'name' => 'Accommodation',  'description' => 'Hotels, resorts, homestays',                'type' => 'service'],
            ['id' => 24, 'name' => 'Transportation', 'description' => 'Tricycles, boats, vans for hire',           'type' => 'service'],
            ['id' => 25, 'name' => 'Tour Package',   'description' => 'Guided tours and packages',                 'type' => 'service'],
            ['id' => 26, 'name' => 'Food & Beverage','description' => 'Restaurants, carinderias, food stalls',     'type' => 'service'],
            ['id' => 27, 'name' => 'Event Services', 'description' => 'Photography, catering, sound system',       'type' => 'service'],
            ['id' => 28, 'name' => 'Wellness & Spa', 'description' => 'Massage, spa, relaxation services',         'type' => 'service'],
        ];

        foreach ($categories as $category) {
            DB::table('categories')->insert([
                'id'          => $category['id'],
                'name'        => $category['name'],
                'description' => $category['description'],
                'type'        => $category['type'],
                'icon'        => null,
                'color'       => null,
                'is_active'   => true,
                'is_archived' => false,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }
}