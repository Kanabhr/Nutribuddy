<?php

namespace Tests\Feature;

use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietDataAccessLog;
use App\Models\Nutrition\DietPlan;
use App\Models\Nutrition\QuestionnaireAnswer;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\User;
use App\Services\Nutrition\ChildDataPortabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChildHealthDataPdfTest extends TestCase
{
    use RefreshDatabase;

    private function child(User $parent): Child
    {
        $child = Child::create(['user_id' => $parent->id, 'name' => 'Ananya <b>R</b>', 'dob' => '2020-05-10', 'sex' => 'girl']);
        $assessment = ChildAssessment::create(['child_id' => $child->id, 'model_level' => 'pro', 'current_weight_kg' => 16.5, 'current_height_cm' => 104, 'allergies' => ['Milk', 'Peanut']]);
        $answers = [5 => ['Favourite foods', ['Poha', 'Idli']], 6 => ['Outdoor play', 'Daily'], 31 => ['Upload blood report', 'blood_reports/secret/lab.pdf']];
        foreach ($answers as $order => [$text, $value]) {
            $question = QuestionnaireQuestion::create(['section' => 'Habits', 'model' => '3 Pro', 'sort_order' => $order, 'question' => $text, 'answer_type' => 'Text', 'is_optional' => true]);
            QuestionnaireAnswer::create(['child_assessment_id' => $assessment->id, 'question_id' => $question->id, 'answer_value' => $value]);
        }
        DietPlan::create(['child_assessment_id' => $assessment->id, 'version' => 1, 'status' => 'active', 'review_status' => 'approved', 'plan_data' => []]);
        DietPlan::create(['child_assessment_id' => $assessment->id, 'version' => 7, 'status' => 'active', 'review_status' => 'pending', 'plan_data' => []]);

        return $child;
    }

    public function test_parent_downloads_a_pdf_and_the_export_is_logged(): void
    {
        $parent = User::factory()->create(['role' => 'customer']);
        $child = $this->child($parent);

        $response = $this->actingAs($parent)->get(route('child-profile.export', $child))->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $this->assertSame(1, DietDataAccessLog::where('action', 'exported_child_data')->where('child_id', $child->id)->count());
    }

    public function test_other_parents_and_guests_are_blocked(): void
    {
        $child = $this->child(User::factory()->create(['role' => 'customer']));

        $this->get(route('child-profile.export', $child))->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('child-profile.export', $child))->assertForbidden();
        $this->assertSame(0, DietDataAccessLog::where('action', 'exported_child_data')->count());
    }

    public function test_content_is_readable_and_leaves_out_unapproved_and_private_details(): void
    {
        $child = $this->child(User::factory()->create(['role' => 'customer']));
        $html = view('pdf.child-health-data', app(ChildDataPortabilityService::class)->buildParentReport($child))->render();

        foreach (['16.5 kg', 'Milk, Peanut', 'Poha, Idli', 'Blood report on file', 'Version 1,', 'Ananya &lt;b&gt;'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['blood_reports/', 'Version 7', 'Ananya <b>'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }

    public function test_child_with_no_assessment_still_exports(): void
    {
        $parent = User::factory()->create(['role' => 'customer']);
        $child = Child::create(['user_id' => $parent->id, 'name' => 'आर्या', 'dob' => '2021-01-01', 'sex' => 'girl']);

        $this->assertStringStartsWith('%PDF', $this->actingAs($parent)->get(route('child-profile.export', $child))->assertOk()->getContent());
    }
}
