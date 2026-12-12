<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NavigationLabelsTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    private function text(DOMXPath $xpath, string $query): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $xpath->evaluate('string('.$query.')'))));
    }

    public function test_staff_menu_labels_match_their_pages_and_account_actions_are_only_in_the_topbar(): void
    {
        $this->checkMenu('employee');
    }

    public function test_admin_menu_labels_match_their_pages_and_management_links_remain_admin_only(): void
    {
        $this->checkMenu('admin');
    }

    private function checkMenu(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));
        $response = $this->actingAs($user)->get('/dashboard')->assertOk();
        $xpath = $this->xpath($response->getContent());
        $groups = [];
        foreach ($xpath->query('//nav[@aria-label="Main navigation"]/section/div') as $group) {
            $groups[] = trim($group->textContent);
        }
        $this->assertSame($role === 'admin'
            ? ['Overview', 'Sales', 'Inventory', 'Administration', 'Cash expenses', 'Activity']
            : ['Overview', 'Sales', 'Inventory', 'Cash expenses', 'Activity'], $groups);
        $this->assertSame(0, $xpath->query('//aside//form')->length);
        $this->assertSame(1, $xpath->query('//header//form[@action="'.route('logout').'"]')->length);
        $this->assertSame(1, $xpath->query('//header//a[@href="'.route('account.index').'"]')->length);

        $links = [];
        foreach ($xpath->query('//nav[@aria-label="Main navigation"]//a') as $link) {
            if (! $link instanceof DOMElement) {
                $this->fail('Navigation links must be HTML elements.');
            }
            $links[$link->getAttribute('href')] = mb_strtolower(trim($link->textContent));
        }
        $this->assertSame($role === 'admin' ? 16 : 11, count($links));
        $this->assertSame('receipts', $links[route('receipts.index')]);
        $this->assertSame($role === 'admin' ? 'stock approvals' : 'my stock requests', $links[route('stock-requests.index')]);
        $expenseRoute = $role === 'admin' ? 'admin.expense-approvals.index' : 'expense-requests.index';
        $this->assertSame($role === 'admin' ? 'expense approvals' : 'expenses', $links[route($expenseRoute)]);
        $this->assertArrayNotHasKey(route($role === 'admin' ? 'expense-requests.index' : 'admin.expense-approvals.index'), $links);
        if ($role !== 'admin') {
            $this->assertArrayNotHasKey(route('expenses.index'), $links);
            $this->assertArrayNotHasKey(route('reports.index'), $links);
            $this->assertArrayNotHasKey(route('admin.users.index'), $links);
        }
        foreach ($links as $url => $label) {
            $page = $this->get($url)->assertOk();
            $document = $this->xpath($page->getContent());
            // The shared topbar identifies the store; page-specific labels live in the title and main heading.
            $this->assertSame('style scout ph · invenpos', $this->text($document, '//header//div[@class="sc-eyebrow"]'), $url);
            $this->assertSame($label.' - invenpos', $this->text($document, '//title'), $url);
            if ($url !== route('dashboard')) {
                $this->assertSame($label, $this->text($document, '(//main//h2)[1]'), $url);
            }
            $active = $document->query('//nav[@aria-label="Main navigation"]//a[@aria-current="page"]');
            $this->assertSame(1, $active->length, $url);
            $activeLink = $active->item(0);
            if (! $activeLink instanceof DOMElement) {
                $this->fail('The active navigation link must be an HTML element.');
            }
            $this->assertSame($url, $activeLink->getAttribute('href'), $url);
        }
    }
}
