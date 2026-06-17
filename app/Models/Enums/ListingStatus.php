<?php

namespace App\Models\Enums;

enum ListingStatus: string
{
    case New = 'new';
    case AiProcessing = 'ai_processing';
    case NeedsData = 'needs_data';
    case Ready = 'ready';
    case Calculated = 'calculated';
    case Qualified = 'qualified';
    case Contacted = 'contacted';
    case Viewed = 'viewed';
    case OfferMade = 'offer_made';
    case Rejected = 'rejected';
    case Archived = 'archived';
}
