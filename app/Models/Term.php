<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One term of the Terms & Conditions master, e.g. "Tax" - "GST Extra"
class Term extends Model
{
    protected $guarded = [];

    // The company this term belongs to
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // How it is shown on a quotation: "Tax - GST Extra"
    public function fullText()
    {
        return $this->title . ' - ' . $this->description;
    }

    // Every term of a company as it is shown on a quotation, for the Terms & Condition list
    public static function options($companyId)
    {
        return self::where('company_id', $companyId)->orderBy('title')->get()->map->fullText()->values();
    }

    /**
     * A term typed on a quotation / sales order (not picked from the list) goes into the master too.
     * "Tax - GST Extra" -> title "Tax", description "GST Extra". Without " - " the title is "General".
     */
    public static function remember($companyId, $text)
    {
        $text = trim($text);

        if ($text === '' || self::options($companyId)->contains($text)) {
            return;
        }

        $parts = explode(' - ', $text, 2);
        [$title, $description] = count($parts) == 2 && trim($parts[0]) !== '' && trim($parts[1]) !== ''
            ? [trim($parts[0]), trim($parts[1])]
            : ['General', $text];

        // A title longer than the column takes: the whole text is the description then
        if (mb_strlen($title) > 100) {
            [$title, $description] = ['General', $text];
        }

        self::firstOrCreate(['company_id' => $companyId, 'title' => $title, 'description' => $description]);
    }
}
