<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            [
                'name' => 'Laptop Pro 15',
                'slug' => 'laptop-pro-15',
                'description' => 'High performance laptop suitable for development and design.',
                'price' => 1200.00,
                'stock_quantity' => 25,
                'is_active' => true,
            ],
            [
                'name' => 'Smartphone X',
                'slug' => 'smartphone-x',
                'description' => 'Modern smartphone with fast processor and high-resolution camera.',
                'price' => 850.00,
                'stock_quantity' => 40,
                'is_active' => true,
            ],
            [
                'name' => 'Wireless Headphones',
                'slug' => 'wireless-headphones',
                'description' => 'Noise cancelling wireless headphones.',
                'price' => 150.00,
                'stock_quantity' => 100,
                'is_active' => true,
            ],
            [
                'name' => 'Mechanical Keyboard',
                'slug' => 'mechanical-keyboard',
                'description' => 'RGB mechanical keyboard for developers and gamers.',
                'price' => 95.00,
                'stock_quantity' => 60,
                'is_active' => true,
            ],
            [
                'name' => 'Gaming Mouse',
                'slug' => 'gaming-mouse',
                'description' => 'Ergonomic gaming mouse with adjustable DPI.',
                'price' => 45.00,
                'stock_quantity' => 80,
                'is_active' => true,
            ],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(
                ['slug' => $product['slug']],
                $product
            );
        }
    }
}
