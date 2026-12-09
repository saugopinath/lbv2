<?php

namespace App\Livewire;

use Livewire\Component;

class BeneficiarySelectionSearch extends Component
{
    public string $searchType = '';

    public string $searchValue = '';

    public array $searchOptions = [
        'name' => 'Applicant Name',
        'mobile' => 'Mobile Number',
        'aadhaar' => 'Aadhaar Number',
        'bank' => 'Bank Account Number',
    ];

    public function updatedSearchType(): void
    {
        if (!array_key_exists($this->searchType, $this->searchOptions)) {
            $this->searchType = '';
        }

        $this->searchValue = '';
    }

    public function render()
    {
        return view('livewire.beneficiary-selection-search');
    }
}