<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Documents\Templates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Local-only synthetic formats so the drafting flow can be exercised. They are not legal formats and are watermarked as samples. */
class SeedSampleTemplates extends Command
{
    protected $signature = 'platform:seed-sample-templates';

    protected $description = 'Create clearly labelled SYNTHETIC sample document formats (local/testing only)';

    public function handle(): int
    {
        if (! Templates::samplesAllowed()) {
            $this->error('Refused: synthetic sample formats are only allowed in local or testing environments.');

            return self::FAILURE;
        }
        $actor = DB::table('users')->where('account_type', 'admin')->orderByRaw("admin_role = 'super_admin' desc")->value('id');
        if (! $actor) {
            $this->error('An Admin account is needed as the creator. Provision the local Admin first.');

            return self::FAILURE;
        }
        foreach (self::samples() as [$meta, $revision]) {
            if (DB::table('document_templates')->where(['title' => $meta['title'], 'is_sample' => true])->exists()) {
                $this->line('Exists: '.$meta['title']);

                continue;
            }
            $id = Templates::create($actor, $meta + ['is_sample' => true], $revision);
            $revisionId = DB::table('template_revisions')->where('document_template_id', $id)->value('id');
            $problems = Templates::publish($actor, $revisionId, []);
            $this->line(($problems ? 'Created (unpublished: '.implode(' ', $problems).'): ' : 'Created and published: ').$meta['title']);
        }

        return self::SUCCESS;
    }

    public static function samples(): array
    {
        $note = 'SYNTHETIC SAMPLE for software testing only. Not a reviewed legal format; replace with an approved format before any real use.';

        return [
            [['title' => 'SYNTHETIC SAMPLE — Civil suit outline', 'category' => 'lawsuit', 'court' => 'Civil Court (sample)', 'state' => 'Uttar Pradesh', 'audience' => 'lawyer'], [
                'usage_guidance' => $note, 'attachments' => ['Copy of identity proof (sample)', 'Supporting documents list (sample)'],
                'fields' => [
                    ['key' => 'court', 'label' => 'Court', 'type' => 'text', 'required' => true],
                    ['key' => 'case_title', 'label' => 'Case title', 'type' => 'text', 'required' => true],
                    ['key' => 'parties', 'label' => 'Parties', 'type' => 'textarea', 'required' => true],
                    ['key' => 'client_name', 'label' => 'Client name', 'type' => 'text', 'required' => true],
                    ['key' => 'facts', 'label' => 'Facts', 'type' => 'textarea', 'required' => true],
                    ['key' => 'relief', 'label' => 'Relief sought', 'type' => 'textarea', 'required' => true],
                    ['key' => 'place', 'label' => 'Place', 'type' => 'text'],
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                ],
                'body' => '<h2>In the {{court}}</h2><p><strong>{{case_title}}</strong></p><p>{{parties}}</p><h3>Facts</h3><p>{{facts}}</p><h3>Relief sought</h3><p>{{relief}}</p><p>Filed on behalf of {{client_name}}.</p><p>Place: {{place}} · Date: {{date}}</p>',
                'sample_values' => ['court' => 'Sample Civil Court', 'case_title' => 'Sample A v. Sample B', 'parties' => 'Sample A (plaintiff) and Sample B (defendant)', 'client_name' => 'Sample A',
                    'facts' => 'Synthetic facts for testing.', 'relief' => 'Synthetic relief for testing.', 'place' => 'Lucknow', 'date' => '2026-12-01'],
            ]],
            [['title' => 'SYNTHETIC SAMPLE — Application to district office (Uttar Pradesh)', 'category' => 'application', 'department' => 'District office (sample)',
                'application_type' => 'General request (sample)', 'state' => 'Uttar Pradesh', 'district' => 'Lucknow', 'audience' => 'both'], [
                    'usage_guidance' => $note, 'attachments' => ['Identity proof (sample)'],
                    'fields' => [
                        ['key' => 'office', 'label' => 'Addressed to (office)', 'type' => 'text', 'required' => true],
                        ['key' => 'applicant_name', 'label' => 'Applicant name', 'type' => 'text', 'required' => true],
                        ['key' => 'address', 'label' => 'Applicant address', 'type' => 'textarea', 'required' => true],
                        ['key' => 'subject', 'label' => 'Subject', 'type' => 'text', 'required' => true],
                        ['key' => 'request', 'label' => 'Request', 'type' => 'textarea', 'required' => true],
                        ['key' => 'language', 'label' => 'Language note', 'type' => 'select', 'options' => ['English', 'हिन्दी']],
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ],
                    'body' => '<p>सेवा में / To,</p><p>{{office}}</p><p><strong>विषय / Subject:</strong> {{subject}}</p><p>महोदय / Sir or Madam,</p><p>{{request}}</p><p>प्रार्थी / Applicant: {{applicant_name}}</p><p>{{address}}</p><p>दिनांक / Date: {{date}} · {{language}}</p>',
                    'sample_values' => ['office' => 'Sample District Office', 'applicant_name' => 'नमूना आवेदक', 'address' => 'Sample address, Lucknow', 'subject' => 'Sample request',
                        'request' => 'यह एक परीक्षण आवेदन है। This is a synthetic test application.', 'language' => 'हिन्दी', 'date' => '2026-12-01'],
                ]],
            [['title' => 'SYNTHETIC SAMPLE — Sale deed structure', 'category' => 'deed', 'deed_type' => 'sale', 'state' => 'Uttar Pradesh', 'audience' => 'lawyer'], [
                'usage_guidance' => $note.' No title verification, stamp duty calculation or registration is performed.', 'attachments' => ['Property papers (sample)', 'Identity proofs of parties (sample)'],
                'fields' => [
                    ['key' => 'seller_name', 'label' => 'Seller name', 'type' => 'text', 'required' => true],
                    ['key' => 'seller_address', 'label' => 'Seller address', 'type' => 'textarea', 'required' => true],
                    ['key' => 'buyer_name', 'label' => 'Buyer name', 'type' => 'text', 'required' => true],
                    ['key' => 'buyer_address', 'label' => 'Buyer address', 'type' => 'textarea', 'required' => true],
                    ['key' => 'property_description', 'label' => 'Property description', 'type' => 'textarea', 'required' => true],
                    ['key' => 'property_identifier', 'label' => 'Khasra / plot / property identifier', 'type' => 'text', 'required' => true],
                    ['key' => 'area', 'label' => 'Area', 'type' => 'text', 'required' => true],
                    ['key' => 'boundary_north', 'label' => 'Boundary — North', 'type' => 'text', 'required' => true],
                    ['key' => 'boundary_south', 'label' => 'Boundary — South', 'type' => 'text', 'required' => true],
                    ['key' => 'boundary_east', 'label' => 'Boundary — East', 'type' => 'text', 'required' => true],
                    ['key' => 'boundary_west', 'label' => 'Boundary — West', 'type' => 'text', 'required' => true],
                    ['key' => 'consideration', 'label' => 'Consideration (₹)', 'type' => 'number', 'required' => true],
                    ['key' => 'witnesses', 'label' => 'Witnesses', 'type' => 'repeat', 'min' => 2, 'required' => true, 'fields' => [
                        ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true], ['key' => 'address', 'label' => 'Address', 'type' => 'text', 'required' => true]]],
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true],
                ],
                'body' => '<h2>विक्रय पत्र (नमूना) / SALE DEED (SYNTHETIC SAMPLE)</h2><p>This sample deed is made on {{date}} between <strong>{{seller_name}}</strong>, {{seller_address}} (Seller) and <strong>{{buyer_name}}</strong>, {{buyer_address}} (Buyer).</p><h3>Property</h3><p>{{property_description}}</p><p>Identifier: {{property_identifier}} · Area: {{area}}</p><h3>Boundaries / चौहद्दी</h3><ul><li>North / उत्तर: {{boundary_north}}</li><li>South / दक्षिण: {{boundary_south}}</li><li>East / पूर्व: {{boundary_east}}</li><li>West / पश्चिम: {{boundary_west}}</li></ul><h3>Consideration</h3><p>₹ {{consideration}}</p><h3>Witnesses / गवाह</h3>{{#witnesses}}<p>{{@number}}. {{name}}, {{address}}</p>{{/witnesses}}',
                'sample_values' => ['seller_name' => 'Sample Seller', 'seller_address' => 'Sample address 1', 'buyer_name' => 'Sample Buyer', 'buyer_address' => 'Sample address 2',
                    'property_description' => 'Synthetic plot for testing', 'property_identifier' => 'SAMPLE-123', 'area' => '100 sq m', 'boundary_north' => 'Road', 'boundary_south' => 'Plot 2',
                    'boundary_east' => 'Plot 3', 'boundary_west' => 'Drain', 'consideration' => '100000', 'witnesses' => [['name' => 'Witness One', 'address' => 'Lucknow'], ['name' => 'Witness Two', 'address' => 'Kanpur']],
                    'date' => '2026-12-01'],
            ]],
        ];
    }
}
