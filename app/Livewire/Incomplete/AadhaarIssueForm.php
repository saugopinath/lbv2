<?php

namespace App\Livewire\Incomplete;

use Livewire\Component;

class AadhaarIssueForm extends Component
{
    public $item;

    public function mount($item = null)
    {
        $this->item = $item;
    }

    public function render()
    {
        return view('livewire.incomplete.aadhaar-issue-form');
    }
}
