<?php

namespace App\Models;

use App\Models\Enums\ListingStatus;
use App\Models\Enums\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Listing extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ListingStatus::class,
            'property_type' => PropertyType::class,
            'asking_price' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'living_space' => 'decimal:2',
            'plot_area' => 'decimal:2',
            'house_fee_total' => 'decimal:2',
            'house_fee_apportionable' => 'decimal:2',
            'house_fee_not_apportionable' => 'decimal:2',
            'is_monument' => 'boolean',
            'current_rent' => 'decimal:2',
            'target_rent' => 'decimal:2',
            'is_vacant' => 'boolean',
            'features' => 'array',
            'energy_data' => 'array',
            'raw_data' => 'array',
            'ai_extracted_data' => 'array',
            'ai_extracted_at' => 'datetime',
            'ai_confidence_score' => 'decimal:2',
            'investment_score' => 'decimal:2',
            'meets_criteria' => 'boolean',
            'criteria_threshold' => 'decimal:2',
            'market_value_estimate' => 'decimal:2',
            'discount_percentage' => 'decimal:2',
            'suggested_offer_price' => 'decimal:2',
            'total_investment' => 'decimal:2',
            'equity_required' => 'decimal:2',
            'loan_amount' => 'decimal:2',
            'kfw_eligible' => 'boolean',
            'kfw_programs' => 'array',
            'kfw_loan_amount' => 'decimal:2',
            'denkmal_afa_total' => 'decimal:2',
            'denkmal_afa_yearly' => 'decimal:2',
            'tax_savings_npv' => 'decimal:2',
            'cash_flow_projection' => 'array',
            'monthly_cash_flow' => 'decimal:2',
            'roi_percentage' => 'decimal:2',
            'net_yield' => 'decimal:2',
            'notary_costs' => 'decimal:2',
            'grunderwerbsteuer' => 'decimal:2',
            'total_acquisition_costs' => 'decimal:2',
            'renovation_estimate' => 'decimal:2',
            'renovation_breakdown' => 'array',
            'risk_factors' => 'array',
            'calculation_assumptions' => 'array',
            'calculation_warnings' => 'array',
            'calculated_at' => 'datetime',
            'agent_contacted_at' => 'datetime',
            'viewing_scheduled_at' => 'datetime',
            'user_flags' => 'array',
            'last_seen_at' => 'datetime',
            'is_active' => 'boolean',
            'is_incomplete' => 'boolean',
        ];
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSource(Builder $query, string $source): Builder
    {
        return $query->where('source', $source);
    }

    public function scopeNeedsProcessing(Builder $query): Builder
    {
        return $query->where('status', ListingStatus::New);
    }
}
