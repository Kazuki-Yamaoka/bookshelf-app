<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDetail = $request->routeIs('*.books.show') || $request->routeIs('books.show');

        $base = [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'isbn' => $this->isbn,
            'published_date' => $this->published_date?->format('Y-m-d') ?? (string) $this->published_date,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'reviews_avg_rating' => $this->reviews_avg_rating !== null
                ? round((float) $this->reviews_avg_rating, 1)
                : null,
            'reviews_count' => (int) ($this->reviews_count ?? 0),
        ];

        if ($isDetail) {
            return $base + [
                'genres' => GenreResource::collection($this->whenLoaded('genres')),
                'user' => UserResource::make($this->whenLoaded('user')),
                'reviews' => ReviewResource::collection($this->whenLoaded('reviews')),
            ];
        }

        return $base + [
            'genre_id' => $this->genres->first()?->id,
            'genre_name' => $this->genres->first()?->name,
            'user_id' => $this->user_id,
            'user_name' => $this->user?->name,
        ];
    }
}
