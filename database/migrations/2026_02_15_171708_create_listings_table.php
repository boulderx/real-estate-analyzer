<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();

            // ===== CRAWLER DATA =====
            $table->string('source')->index(); // 'immoscout24', 'immowelt'
            $table->string('external_id')->index(); // external sites ID
            $table->string('url', 1000);
            $table->text('raw_html')->nullable();
            $table->json('raw_data')->nullable();

            // ===== STATUS PIPELINE =====
            $table->enum('status', [
                'new',              // Just crawled
                'ai_processing',    // Claude is extracting
                'needs_data',       // Missing critical info - user action needed
                'ready',            // All data present, ready to calculate
                'calculated',       // Investment analysis done
                'qualified',        // Meets your criteria (>= 20% etc)
                'contacted',        // Agent contacted
                'viewed',           // You saw the property
                'offer_made',       // Price suggestion sent
                'rejected',         // Doesn't fit criteria
                'archived'          // No longer relevant
            ])->default('new')->index();

            // ===== BASIC INFO (from crawler) =====
            $table->string('title')->nullable();
            $table->decimal('asking_price', 12, 2)->nullable()->index(); // Angebotspreis

            // ===== PROPERTY DETAILS (AI extracted) =====
            // Address
            $table->string('street')->nullable();
            $table->string('house_number')->nullable();
            $table->string('postal_code')->nullable()->index();
            $table->string('city')->nullable()->index();
            $table->string('district')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Property Type & Size
            $table->enum('property_type', [
                'apartment', 'house', 'multi_family',
                'commercial', 'mixed_use'
            ])->nullable()->index();
            $table->decimal('living_space', 8, 2)->nullable(); // m² Wohnfläche
            $table->decimal('plot_area', 10, 2)->nullable(); // Grundstücksfläche
            $table->integer('rooms')->nullable();
            $table->integer('bedrooms')->nullable();
            $table->integer('bathrooms')->nullable();
            $table->integer('year_built')->nullable()->index();
            $table->integer('year_renovated')->nullable();

            // Monthly Costs
            $table->decimal('house_fee_total', 8, 2)->nullable(); // Hausgeld
            $table->decimal('house_fee_apportionable', 8, 2)->nullable(); // Hausgeld umlagefähig
            $table->decimal('house_fee_not_apportionable', 8, 2)->nullable(); // Hausgeld nicht umlagefähig

            // Monument Status
            $table->boolean('is_monument')->default(false)->index();
            $table->string('monument_type')->nullable();
            $table->text('monument_notes')->nullable();

            // Condition
            $table->enum('condition', [
                'first_occupancy', 'mint_condition', 'refurbished',
                'modernized', 'needs_renovation', 'dilapidated'
            ])->nullable();

            // Rental Info
            $table->decimal('current_rent', 8, 2)->nullable();
            $table->decimal('target_rent', 8, 2)->nullable();
            $table->boolean('is_vacant')->nullable();

            // vermietet/ nicht
            // aktuelle miete(n)
            // letzte Erhöhungen

            // Miete IST/SOLL (qm Preis)

            // Was muss gemacht werden/ Sanierungszustand?
            // Wer verkauft? Warum wird verkauft?
            // Baulicher Zustand

            // Features (JSON for flexibility)
            $table->json('features')->nullable(); // balcony, elevator, parking, etc.
            $table->json('energy_data')->nullable();

            // ===== AI EXTRACTION METADATA =====
            $table->json('ai_extracted_data')->nullable(); // Full Claude response
            $table->timestamp('ai_extracted_at')->nullable();
            $table->decimal('ai_confidence_score', 3, 2)->nullable();

            // ===== CALCULATIONS =====
            // Investment Score
            $table->decimal('investment_score', 5, 2)->nullable()->index(); // 0-100
            $table->boolean('meets_criteria')->default(false)->index();
            $table->decimal('criteria_threshold', 5, 2)->nullable(); // e.g., 20% discount

            // Financial Analysis
            $table->decimal('market_value_estimate', 12, 2)->nullable();
            $table->decimal('discount_percentage', 5, 2)->nullable()->index(); // Key metric!
            $table->decimal('suggested_offer_price', 12, 2)->nullable();

            // Total Investment
            $table->decimal('total_investment', 12, 2)->nullable();
            $table->decimal('equity_required', 12, 2)->nullable();
            $table->decimal('loan_amount', 12, 2)->nullable();

            // KfW Financing
            $table->boolean('kfw_eligible')->nullable()->index();
            $table->json('kfw_programs')->nullable();
            $table->decimal('kfw_loan_amount', 12, 2)->nullable();

            // Denkmal Tax Benefits
            $table->decimal('denkmal_afa_total', 12, 2)->nullable();
            $table->decimal('denkmal_afa_yearly', 12, 2)->nullable();
            $table->decimal('tax_savings_npv', 12, 2)->nullable();

            // Cash Flow & Returns
            $table->json('cash_flow_projection')->nullable(); // 10-year projection
            $table->decimal('monthly_cash_flow', 8, 2)->nullable();
            $table->decimal('roi_percentage', 5, 2)->nullable()->index();
            $table->decimal('net_yield', 5, 2)->nullable();

            // Purchase Costs // Nebenkosten
            $table->decimal('notary_costs', 10, 2)->nullable();
            $table->decimal('grunderwerbsteuer', 10, 2)->nullable();
            $table->decimal('total_acquisition_costs', 10, 2)->nullable();

            // Renovation
            $table->decimal('renovation_estimate', 12, 2)->nullable();
            $table->json('renovation_breakdown')->nullable();

            // Risk
            $table->enum('risk_level', ['low', 'medium', 'high', 'very_high'])->nullable();
            $table->json('risk_factors')->nullable();

            // Calculation metadata
            $table->json('calculation_assumptions')->nullable();
            $table->json('calculation_warnings')->nullable();
            $table->timestamp('calculated_at')->nullable();

            // ===== USER INTERACTION =====
            // Agent Contact
            $table->string('agent_name')->nullable();
            $table->string('agent_phone')->nullable();
            $table->string('agent_email')->nullable();
            $table->timestamp('agent_contacted_at')->nullable();
            $table->timestamp('viewing_scheduled_at')->nullable();

            // User Notes
            $table->text('user_notes')->nullable();
            $table->json('user_flags')->nullable(); // favorite, watch, etc.

            // ===== METADATA =====
            $table->timestamp('last_seen_at')->nullable(); // Last time crawler found it
            $table->integer('crawl_count')->default(1);
            $table->boolean('is_active')->default(true)->index();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
