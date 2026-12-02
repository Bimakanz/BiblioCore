<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class MangaLayout extends Component
{
    public ?string $title;

    public ?string $description;

    public ?string $ogImage;

    public function __construct(
        ?string $title = null,
        ?string $description = null,
        ?string $ogImage = null,
    ) {
        $this->title = $title;
        $this->description = $description;
        $this->ogImage = $ogImage;
    }

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.manga');
    }
}
