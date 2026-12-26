<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use App\Service\Payments\StudentPricing;

class CreateController extends Controller
{
    public function __invoke(StudentPricing $pricing) {
        $roles = User::getRoles();
        $courses = Course::orderBy('title')->get(['id', 'title', 'price_cents']);

        return view('admin.users.create', compact('roles', 'courses') + [
            'priceForm' => ['courseIds' => [], 'amountCents' => null, 'guess' => true, 'package' => $pricing->packagePrice()],
        ]);
    }
}
