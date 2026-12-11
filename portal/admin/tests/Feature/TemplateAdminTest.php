<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TemplateAdminTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    public function test_template_lifecycle_requires_review_and_keeps_published_revisions_immutable(): void
    {
        $admin = $this->account('admin');
        $this->actingAs($admin)->post('/templates', ['title' => 'District application', 'category' => 'application', 'state' => 'Uttar Pradesh', 'audience' => 'lawyer'])->assertRedirect();
        $id = DB::table('document_templates')->value('id');
        $this->actingAs($admin)->post("/templates/$id/revisions/1", ['body' => '<p>{{name}}</p><script>x()</script>', 'fields' => '[{"key":"name","label":"Name","type":"text","required":true}]',
            'sample_values' => '{"name":"नमूना"}', 'attachments' => "ID proof\n"])->assertRedirect();
        $this->assertSame('<p>{{name}}</p>', DB::table('template_revisions')->value('body'));
        $this->actingAs($admin)->post("/templates/$id/revisions/1", ['fields' => 'not json'])->assertSessionHasErrors('fields');
        $this->actingAs($admin)->get("/templates/$id")->assertOk()->assertSee('Preview PDF');
        $this->actingAs($admin)->get("/templates/$id/revisions/1/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($admin)->post("/templates/$id/revisions/1/publish", ['confirm_publish' => '1'])->assertSessionHasErrors('publish');
        $this->actingAs($admin)->post("/templates/$id/revisions/1/publish", ['confirm_publish' => '1', 'reviewer_name' => 'Reviewer', 'review_date' => '2026-12-01',
            'review_evidence' => 'Written approval ref 7'])->assertRedirect();
        $this->assertDatabaseHas('template_revisions', ['revision' => 1, 'status' => 'published', 'reviewer_name' => 'Reviewer']);
        $this->actingAs($admin)->post("/templates/$id/revisions/1", ['body' => '<p>changed</p>'])->assertConflict();
        $this->actingAs($admin)->post("/templates/$id/revisions")->assertRedirect();
        $this->actingAs($admin)->post("/templates/$id/revisions")->assertConflict();
        $this->actingAs($admin)->post("/templates/$id/revisions/2/publish", ['confirm_publish' => '1', 'reviewer_name' => 'Reviewer', 'review_date' => '2026-12-02', 'review_evidence' => 'Ref 8'])->assertRedirect();
        $this->assertSame(['retired', 'published'], DB::table('template_revisions')->orderBy('revision')->pluck('status')->all());
        $this->assertDatabaseHas('audit_events', ['action' => 'template.published']);
    }

    public function test_template_management_needs_capability(): void
    {
        $support = $this->account('admin');
        $support->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $this->actingAs($support)->get('/templates')->assertForbidden();
        $support->forceFill(['admin_capabilities' => json_encode(['manage_templates'])])->save();
        $this->actingAs($support)->get('/templates')->assertOk();
    }
}
