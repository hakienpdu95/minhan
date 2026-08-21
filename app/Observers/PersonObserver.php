<?php

namespace App\Observers;

use App\Models\Person;

class PersonObserver
{
    public function created(Person $person): void
    {
        $this->syncUserName($person);
    }

    public function updated(Person $person): void
    {
        if ($person->wasChanged('full_name')) {
            $this->syncUserName($person);
        }
    }

    private function syncUserName(Person $person): void
    {
        if ($person->user_id === null) {
            return;
        }

        $person->user()->update(['name' => $person->full_name]);
    }
}
