<?php

namespace App\Policies;

use App\Models\Book;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BookPolicy
{
    /**
     * 書籍を編集できるか判定する
     *
     * @param  User  $user
     * @param  Book  $book
     * @return bool
     */
    public function edit(User $user, Book $book): bool
    {
        return $user->id === $book->user_id;
    }

    /**
     * 書籍を更新できるか判定する
     *
     * @param  User  $user
     * @param  Book  $book
     * @return bool
     */
    public function update(User $user, Book $book): bool
    {
        return $user->id === $book->user_id;
    }

    /**
     * 書籍を削除できるか判定する
     *
     * @param  User  $user
     * @param  Book  $book
     * @return bool
     */
    public function delete(User $user, Book $book): bool
    {
        return $user->id === $book->user_id;
    }
}
