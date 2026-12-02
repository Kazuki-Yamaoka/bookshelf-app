<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
    /**
     * レビューを編集できるか判定する
     *
     * @param  User  $user
     * @param  Review  $review
     * @return bool
     */
    public function edit(User $user, Review $review): bool
    {
        return $user->id === $review->user_id;
    }

    /**
     * レビューを更新できるか判定する
     *
     * @param  User  $user
     * @param  Review  $review
     * @return bool
     */
    public function update(User $user, Review $review): bool
    {
        return $user->id === $review->user_id;
    }

    /**
     * レビューを削除できるか判定する
     *
     * @param  User  $user
     * @param  Review  $review
     * @return bool
     */
    public function delete(User $user, Review $review): bool
    {
        return $user->id === $review->user_id;
    }
}
