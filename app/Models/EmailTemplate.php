<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = ['key', 'name', 'subject', 'body', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function render(array $data): array
    {
        $replace = function (?string $text) use ($data) {
            foreach ($data as $key => $value) {
                $text = str_replace(['{{ '.$key.' }}', '{{'.$key.'}}'], (string) $value, $text);
            }

            return $text;
        };

        return ['subject' => $replace($this->subject), 'body' => $replace($this->body)];
    }
}
