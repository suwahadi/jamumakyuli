<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;

class ReviewLoginController extends Controller
{
    public function __invoke(Product $product): RedirectResponse
    {
        abort_unless($product->is_active, 404);

        session()->put('url.intended', route('products.show', $product->slug).'#reviews');

        return redirect()->route('login');
    }
}
