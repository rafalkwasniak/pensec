<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CourseTest extends TestCase
{
    public function test_the_landing_page_is_public(): void
    {
        $this->get('/course')
            ->assertOk()
            ->assertSee('Kurs audytu infrastruktury wewnętrznej');
    }

    public function test_the_programme_lists_every_lesson_of_the_manifest(): void
    {
        $chapters = File::json(resource_path('course/structure.json'))['chapters'];
        $page = $this->get('/course');
        $count = 0;

        foreach ($chapters as $chapter) {
            $page->assertSee($chapter['title']);
            foreach ($chapter['lessons'] as $file => $title) {
                $page->assertSee('href="/course/'.$chapter['dir'].'/'.$file.'"', false)->assertSee($title);
                $count++;
            }
        }

        $page->assertSee(count($chapters).' rozdziałów, '.$count.' lekcji, test końcowy')
            ->assertSee('13 lekcji')
            ->assertSee('4 lekcje')
            ->assertDontSee('sprawdz-sie');
    }

    public function test_a_lesson_lists_its_chapter_and_marks_itself(): void
    {
        $html = $this->get('/course/02-dostep-l2/06')->assertOk()->getContent();

        foreach (['01', '05', 'sprawdz-sie'] as $lesson) {
            $this->assertStringContainsString('href="/course/02-dostep-l2/'.$lesson.'"', $html);
        }
        $this->assertStringNotContainsString('href="/course/03-', $html);
        $this->assertMatchesRegularExpression('/data-lesson="02-dostep-l2\/06"\s+aria-current="page"/', $html);
    }

    public function test_the_chapter_questions_never_ship_the_answers(): void
    {
        $this->get('/course/02-dostep-l2/sprawdz-sie')
            ->assertOk()
            ->assertSee('type="radio"', false)
            ->assertDontSee('correct');
    }

    public function test_start_redirects_to_the_first_lesson(): void
    {
        $this->get('/course/start')
            ->assertRedirect('/course/00-wprowadzenie/01');
    }

    public function test_a_lesson_renders_with_its_manifest_name(): void
    {
        // The title comes from resources/course/structure.json, not the file
        // name, so this proves the manifest is what names the lesson.
        $this->get('/course/00-wprowadzenie/01')
            ->assertOk()
            ->assertSee('Wprowadzenie do testów penetracyjnych')
            ->assertSee('Początek kursu');
    }

    public function test_the_former_book_addresses_lead_to_the_course(): void
    {
        $this->get('/course/ksiazka')->assertStatus(301)->assertRedirect('/course');
        $this->get('/course/po-kursie/ksiazka')->assertStatus(301)->assertRedirect('/course');
    }

    public function test_the_last_topic_leads_to_the_exam(): void
    {
        $this->get('/course/08-raport/sprawdz-sie')
            ->assertOk()
            ->assertSee('Rozpocznij egzamin');
    }

    public function test_a_lesson_absent_from_the_manifest_is_not_found(): void
    {
        // The file pattern matches, but the manifest does not list it.
        $this->get('/course/00-wprowadzenie/zzz')->assertNotFound();
    }

    public function test_an_unknown_chapter_is_not_found(): void
    {
        $this->get('/course/99-nie-ma/01')->assertNotFound();
    }

    /**
     * The manifest is the whole defence: only lessons it lists are served, and
     * the slug is never used to build a path. Pin down that nothing can be
     * reached outside the enumerated set.
     */
    public function test_it_cannot_be_walked_out_of_the_course_directory(): void
    {
        foreach ([
            '/course/../.env',
            '/course/..%2F..%2F.env',
            '/course/....//....//.env',
            '/course/%2e%2e%2f.env',
            '/course/00-wprowadzenie/../../config/app',
        ] as $attempt) {
            $this->get($attempt)->assertNotFound();
        }
    }
}
