<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\ServiceCategory;

class Catalog
{
    public static function technicalColumns(string $key): array
    {
        return $key === 'services'
            ? ['id', 'service_category_id', 'code', 'name', 'description', 'estimated_duration_minutes', 'warranty_days', 'is_active', 'created_at', 'updated_at']
            : ['id', 'product_category_id', 'code', 'barcode', 'name', 'description', 'brand', 'model', 'unit_of_measure', 'warranty_days', 'technical_specifications', 'is_active', 'created_at', 'updated_at'];
    }

    public static function definition(string $key): array
    {
        return match ($key) {
            'services' => ['key' => 'services', 'model' => Service::class, 'categoryModel' => ServiceCategory::class, 'foreignKey' => 'service_category_id', 'label' => 'Serviços', 'singular' => 'serviço', 'categoryRoute' => 'service-categories', 'priceField' => 'price'],
            'products' => ['key' => 'products', 'model' => Product::class, 'categoryModel' => ProductCategory::class, 'foreignKey' => 'product_category_id', 'label' => 'Produtos', 'singular' => 'produto', 'categoryRoute' => 'product-categories', 'priceField' => 'sale_price'],
            default => abort(404),
        };
    }
}
