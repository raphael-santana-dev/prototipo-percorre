<?php

namespace App\Modules\Escola\Domain\Models;

use App\Traits\RegistraAuditoria;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Escola extends Model
{
    use SoftDeletes, RegistraAuditoria;

    public const CACHE_FILTROS_KEY = 'escolas:filtros_distintos:v1';

    protected $table = 'escolas';

    protected $fillable = [
        'nome',
        'tipo',
        'cep',
        'logradouro',
        'numero',
        'complemento',
        'unidade',
        'bairro',
        'municipio',
        'uf',
        'estado',
        'regiao',
        'ibge',
        'gia',
        'ddd',
        'siafi',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    protected static function booted(): void
    {
        $limparCache = static fn () => Cache::forget(self::CACHE_FILTROS_KEY);

        static::saved($limparCache);
        static::deleted($limparCache);
        static::restored($limparCache);
    }

    protected function cep(): Attribute
    {
        return Attribute::make(
            set: function (?string $value): ?string {
                $digits = preg_replace('/\D+/', '', (string) $value);

                return $digits !== '' ? substr($digits, 0, 8) : null;
            },
        );
    }

    protected function uf(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => filled($value) ? mb_strtoupper(trim($value)) : null,
        );
    }

    protected function cepFormatado(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if (! $this->cep || strlen($this->cep) !== 8) {
                    return $this->cep;
                }

                return substr($this->cep, 0, 5) . '-' . substr($this->cep, 5, 3);
            },
        );
    }

    protected function enderecoResumido(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $partes = array_filter([
                    $this->logradouro ? trim($this->logradouro . ($this->numero ? ", {$this->numero}" : '')) : null,
                    $this->bairro,
                ]);

                return count($partes) > 0 ? implode(' - ', $partes) : null;
            },
        );
    }
}