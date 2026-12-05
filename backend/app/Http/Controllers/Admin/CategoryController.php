<?php

namespace App\Http\Controllers\Admin;

use App\Models\Category;

class CategoryController extends TaxonomyController
{
    protected string $model = Category::class;

    protected string $table = 'categories';

    protected string $label = 'Category';
}
