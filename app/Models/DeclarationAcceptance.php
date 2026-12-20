<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeclarationAcceptance extends Model
{
    public const CURRENT_VERSION = '2026-12-20-v1';

    public const TITLE = 'LOCORA – User Safety, Responsibility and Participation Declaration';

    public const CHECKBOX_LABEL = 'I have read and understood the LOCORA User Safety, Responsibility and Participation Declaration, and I agree to follow its applicable terms.';

    protected $fillable = [
        'user_id',
        'declaration_version',
        'accepted',
        'accepted_at',
        'role_at_acceptance',
    ];

    protected function casts(): array
    {
        return [
            'accepted' => 'boolean',
            'accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function declarationPoints(): array
    {
        return [
            'Community-submitted information may be incomplete, inaccurate, or outdated.',
            'External maps and third-party services may contain errors or delayed updates.',
            'Independently verify routes, access permissions, weather conditions, fees, and opening hours before travelling.',
            'Respect private property, restricted areas, local communities, and the natural environment.',
            'Avoid dangerous, restricted, or prohibited locations.',
            'Contributors must submit truthful information and hold permission to upload every photograph they share.',
            'Administrator verification confirms review of submitted information — it does not guarantee the safety of any location.',
            'LOCORA is not an emergency, medical, rescue, or professional travel safety service.',
            'Always contact appropriate official authorities directly in case of an emergency.',
        ];
    }
}
