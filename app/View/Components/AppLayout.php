<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * Título de la pestaña: sin esta propiedad, <x-app-layout title="..."> quedaba en la bolsa de
     * atributos, la vista no veía $title y todas las páginas se titulaban igual.
     */
    public function __construct(public ?string $title = null) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app');
    }
}
