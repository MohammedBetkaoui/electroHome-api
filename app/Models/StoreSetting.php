<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    protected $fillable = [
        'code',
        'shop_name',
        'support_email',
        'phone',
        'whatsapp',
        'address',
        'facebook',
        'instagram',
        'tiktok',
        'youtube',
        'working_days',
        'opening_time',
        'closing_time',
    ];

    /**
     * @return array<string, string>
     */
    public static function defaultAttributes(): array
    {
        return [
            'shop_name' => 'ElectroHome',
            'support_email' => 'support@electrohome.dz',
            'phone' => '+213 35 68 12 34',
            'whatsapp' => '+213 555 00 00 00',
            'address' => 'Rue Mohamed Boudiaf, Centre-ville, Bordj Bou Arreridj 34000',
            'facebook' => 'https://facebook.com/electrohome.dz',
            'instagram' => 'https://instagram.com/electrohome.dz',
            'tiktok' => 'https://tiktok.com/@electrohome.dz',
            'youtube' => 'https://youtube.com/@electrohome-dz',
            'working_days' => 'Lundi - Samedi',
            'opening_time' => '09:00',
            'closing_time' => '19:00',
        ];
    }

    public static function singleton(): self
    {
        return static::query()->firstOrCreate(
            ['code' => 'default'],
            static::defaultAttributes()
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toApiArray(): array
    {
        return [
            'shopName' => (string) ($this->shop_name ?? ''),
            'supportEmail' => (string) ($this->support_email ?? ''),
            'phone' => (string) ($this->phone ?? ''),
            'whatsapp' => (string) ($this->whatsapp ?? ''),
            'address' => (string) ($this->address ?? ''),
            'facebook' => (string) ($this->facebook ?? ''),
            'instagram' => (string) ($this->instagram ?? ''),
            'tiktok' => (string) ($this->tiktok ?? ''),
            'youtube' => (string) ($this->youtube ?? ''),
            'workingDays' => (string) ($this->working_days ?? ''),
            'openingTime' => (string) ($this->opening_time ?? ''),
            'closingTime' => (string) ($this->closing_time ?? ''),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}