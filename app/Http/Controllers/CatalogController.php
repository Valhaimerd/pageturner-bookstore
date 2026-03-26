<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Review;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index(Request $request)
    {
        $selectedCategory = $request->query('category');

        $categories = Category::where('is_active', true)
            ->orderBy('name')
            ->get();

        $books = Book::with(['category', 'reviews'])
            ->where('status', 'active')
            ->when($selectedCategory, function ($query) use ($selectedCategory) {
                $query->whereHas('category', function ($categoryQuery) use ($selectedCategory) {
                    $categoryQuery->where('slug', $selectedCategory);
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('catalog.index', compact('books', 'categories', 'selectedCategory'));
    }

    public function show(Book $book, Request $request)
    {
        abort_if($book->status !== 'active', 404);

        $book->load([
            'category',
            'reviews' => function ($query) {
                $query->where('is_visible', true)->latest();
            },
            'reviews.user',
        ]);

        $averageRating = round((float) $book->reviews->avg('rating'), 1);
        $reviewCount = $book->reviews->count();

        $canReview = false;
        $purchased = false;
        $userReview = null;

        if ($request->user() && $request->user()->isCustomer()) {
            $userId = $request->user()->id;

            $purchased = OrderItem::where('book_id', $book->id)
                ->whereHas('order', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                      ->where('status', '!=', 'cancelled');
                })
                ->exists();

            $userReview = Review::where('user_id', $userId)
                ->where('book_id', $book->id)
                ->first();

            $canReview = $purchased; // if purchased, allow create or edit
        }

        return view('catalog.show', compact(
            'book',
            'averageRating',
            'reviewCount',
            'canReview',
            'purchased',
            'userReview'
        ));
    }
}
