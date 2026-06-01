<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'sku', 'description', 'price'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Transient sensitive value backed by HashiCorp Vault, not the database.
     *
     * Declared as a real property so Eloquent never tries to persist it as a
     * column. The controller hydrates it from Vault on read and pushes it back
     * to Vault on write.
     */
    public ?string $secret = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    /**
     * Logical path under which this product's secret lives in Vault.
     */
    public function vaultPath(): string
    {
        return 'products/'.$this->getKey();
    }
}
