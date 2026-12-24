<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Modules\Accounts\Models\LegalDocument;
use Illuminate\View\View;

class LegalDocumentController
{
    public function terms(): View
    {
        return $this->show(LegalDocument::TERMS);
    }

    public function privacy(): View
    {
        return $this->show(LegalDocument::PRIVACY);
    }

    private function show(string $type): View
    {
        $document = LegalDocument::current($type);
        abort_if($document === null, 404);

        return view('legal.show', ['document' => $document]);
    }
}
