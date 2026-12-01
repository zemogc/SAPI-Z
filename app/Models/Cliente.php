<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    use HasFactory;

    public const TIPOS = ['comprador', 'vendedor', 'arrendatario'];

    protected $table = 'clientes';

    protected $fillable = ['nombre', 'apellido', 'telefono', 'email', 'tipo'];

    public function transacciones(): HasMany
    {
        return $this->hasMany(Transaccion::class);
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido}");
    }

    public function getInicialesAttribute(): string
    {
        return mb_strtoupper(mb_substr($this->nombre, 0, 1).mb_substr($this->apellido, 0, 1));
    }

    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        if (blank($texto)) {
            return $query;
        }

        // Cada palabra debe aparecer en alguna columna: "Juan Pablo Gómez" (el nombre completo que
        // muestra el listado) mezcla nombre y apellido y antes no coincidía con ninguna de las dos
        foreach (preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [trim($texto)] as $palabra) {
            $patron = patron_like($palabra);

            $query->where(function (Builder $q) use ($patron) {
                foreach (['nombre', 'apellido', 'email', 'telefono'] as $columna) {
                    $q->orWhereRaw("{$columna} like ? escape '!'", [$patron]);
                }
            });
        }

        return $query;
    }
}
