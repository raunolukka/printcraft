<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property bool $is_company
 * @property string $name
 * @property string|null $reg_code
 * @property string|null $contact_person
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string $language
 * @property string|null $notes
 */
#[Fillable(['is_company', 'name', 'reg_code', 'contact_person', 'email', 'phone', 'address', 'language', 'notes'])]
class Customer extends Model
{
    protected $attributes = [
        'is_company' => false,
        'language' => 'et',
    ];

    protected function casts(): array
    {
        return [
            'is_company' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
