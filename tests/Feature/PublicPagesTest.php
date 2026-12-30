<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    public function test_the_public_pages_render(): void
    {
        foreach (['/', '/tests', '/contact', '/course', '/jak-przebiega-audyt', '/wiedza', '/polityka-prywatnosci'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_the_footer_links_the_key_pages_on_every_public_page(): void
    {
        foreach (['/', '/course', '/wiedza'] as $path) {
            $this->get($path)
                ->assertSee('href="/wiedza"', false)
                ->assertSee('href="/jak-przebiega-audyt"', false)
                ->assertSee('href="/polityka-prywatnosci"', false);
        }
    }

    public function test_the_privacy_policy_renders_with_its_heading(): void
    {
        $this->get('/polityka-prywatnosci')
            ->assertOk()
            ->assertSee('Polityka prywatności')
            ->assertSee('rel="canonical"', false);
    }

    public function test_the_home_and_course_pages_carry_structured_data(): void
    {
        $this->get('/')->assertSee('application/ld+json', false)->assertSee('"@type":"Organization"', false);
        $this->get('/course')->assertSee('"@type":"Course"', false);
    }

    public function test_every_public_page_has_a_canonical_and_a_heading(): void
    {
        $this->get('/')->assertSee('rel="canonical"', false);

        $this->get('/tests')->assertSee('rel="canonical"', false)->assertSee('Pełny zakres badania');
        $this->get('/contact')->assertSee('rel="canonical"', false)->assertSee('Wycena i pytania');
    }

    public function test_the_retired_faq_redirects_to_the_knowledge_base(): void
    {
        $this->get('/faq')->assertStatus(301)->assertRedirect('/wiedza');
    }

    public function test_the_subpages_carry_an_open_graph_card(): void
    {
        foreach (['/tests', '/contact', '/course', '/jak-przebiega-audyt', '/wiedza', '/polityka-prywatnosci'] as $path) {
            $this->get($path)
                ->assertSee('property="og:title"', false)
                ->assertSee('images/pensec-share.png', false);
        }
    }

    public function test_the_home_page_offers_the_quote_form(): void
    {
        $this->get('/')->assertSee('action="'.route('contact.lead').'"', false)->assertSee('name="message"', false);

        $this->from('/')->followingRedirects()
            ->post('/contact', ['name' => 'Jan', 'email' => 'niepoprawny', 'message' => 'Dwa zakłady'])
            ->assertOk()
            ->assertSee('Formularz wymaga poprawy zaznaczonych pól.')
            ->assertSee('id="email-error"', false)
            ->assertSee('Dwa zakłady');
    }

    public function test_every_plant_tab_controls_a_panel_and_one_is_chosen(): void
    {
        $html = $this->get('/')->getContent();

        preg_match_all('/aria-controls="(miejsce-[a-z]+)"/', $html, $tabs);
        $this->assertCount(4, $tabs[1]);
        foreach ($tabs[1] as $panel) {
            $this->assertStringContainsString('id="'.$panel.'"', $html);
        }
        $this->assertSame(1, substr_count($html, 'aria-selected="true"'));
        $this->assertSame(1, substr_count($html, 'place-panel is-active'));
    }

    public function test_the_scope_page_lists_credential_hygiene(): void
    {
        $this->get('/tests')->assertSee('Higiena poświadczeń')->assertSee('Weryfikacja domyślnych haseł usług zdalnych');
    }

    public function test_the_scope_page_shows_every_test_from_the_scope_file(): void
    {
        $scope = File::json(resource_path('scope.json'));
        $page = $this->get('/tests')->assertSee('id="scope-search"', false);
        $count = 0;

        foreach ($scope['areas'] as $area) {
            $this->assertArrayHasKey($area['place'], $scope['places']);
            $page->assertSee($area['title']);
            foreach ($area['tests'] as $test) {
                $page->assertSee($test['name']);
                $count++;
            }
        }

        $page->assertSee('Liczba testów: '.$count);
    }

    public function test_the_contact_page_shows_what_to_correct_in_the_form(): void
    {
        $this->from('/contact')->followingRedirects()
            ->post('/contact', ['name' => 'Jan', 'email' => 'niepoprawny', 'message' => 'Dwa zakłady'])
            ->assertOk()
            ->assertSee('Wycena i pytania')
            ->assertSee('id="email-error"', false)
            ->assertSee('Dwa zakłady');
    }

    public function test_an_article_lists_the_others_and_marks_itself(): void
    {
        $articles = File::json(resource_path('articles/articles.json'));
        $articles = $articles['articles'] ?? $articles;
        $html = $this->get('/wiedza/'.$articles[0]['slug'])->assertOk()->getContent();

        foreach ($articles as $article) {
            $this->assertStringContainsString('href="/wiedza/'.$article['slug'].'"', $html);
        }
        $this->assertSame(1, preg_match_all('/<a href="\/wiedza\/[^"]+"\s+aria-current="page"/', $html));
    }

    public function test_a_page_never_loads_both_stylesheets(): void
    {
        foreach (['/', '/tests', '/contact', '/jak-przebiega-audyt', '/wiedza', '/polityka-prywatnosci', '/course', '/course/00-wprowadzenie/01', '/course/exam'] as $path) {
            $html = $this->get($path)->getContent();
            $this->assertStringNotContainsString('assets/app-', $html, $path);
        }
    }

    public function test_the_share_image_has_the_size_the_card_declares(): void
    {
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('images/pensec-share.png')), 0, 2));
    }

    public function test_a_wrong_address_leads_back_to_the_site(): void
    {
        $this->get('/nie-ma-takiej-strony')
            ->assertNotFound()
            ->assertSee('Nie ma takiej strony')
            ->assertSee('href="/tests"', false);

        // The probe still gets JSON, not a web page.
        $this->get('/api/v1/nie-ma')->assertNotFound()->assertJsonStructure(['message']);
    }
}
