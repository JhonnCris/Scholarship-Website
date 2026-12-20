<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;

final class SavedSearches
{
    public const SETS = ['levels', 'categories', 'regions', 'coverage', 'type', 'status'];

    public const FIELDS = ['q', 'program', 'provider', 'cycle', 'by', 'sort'];

    public function configurations(int $user)
    {
        $searches = DB::table('saved_searches')->where('user_id', $user)->orderBy('name')->get()->keyBy('id');
        foreach ($searches as $row) {
            $row->filters = array_filter(array_intersect_key((array) $row, array_flip(self::FIELDS)), fn ($v) => $v !== null);
        }
        foreach (self::SETS as $key) {
            $values = DB::table('saved_filter_'.$key)->whereIn('search_id', $searches->keys())->orderBy('value')->get();
            foreach ($values as $v) {
                $searches[$v->search_id]->filters[$key][] = (string) $v->value;
            }
        }

        return $searches;
    }
}
