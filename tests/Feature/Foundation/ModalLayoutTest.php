<?php

namespace Tests\Feature\Foundation;

use Tests\TestCase;

/**
 * Every modal is an x-ui.modal: the panel is bounded by the viewport and only its body scrolls
 * between a fixed header and footer. The browser walk-through checks the real geometry on
 * desktop, laptop, tablet and phone sizes; this guards the markup it relies on.
 */
class ModalLayoutTest extends TestCase
{
    public function test_modal_panel_is_bounded_and_only_its_body_scrolls(): void
    {
        $html = $this->actingAs($this->staff('administrator'))->get('/admin/matching-rules')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-modal\b/', $html);
        // Panel: a column bounded by the visible viewport height.
        $this->assertStringContainsString('flex max-h-[calc(100dvh-1rem)]', $html);
        $this->assertStringContainsString('sm:max-h-[90dvh]', $html);
        // Body: the only scroll area, never sideways, does not hand its scroll to the page.
        $this->assertMatchesRegularExpression('/data-modal-body class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain/', $html);
        // Escape closes only the modal it was pressed in (stacked modals).
        $this->assertStringContainsString('x-on:keydown.escape.stop="open = false"', $html);
        $this->assertStringNotContainsString('x-on:keydown.escape.window="open = false"', $html);
    }

    public function test_no_modal_content_adds_its_own_scroll_box(): void
    {
        // A height limit inside a modal body would be a second scrollbar inside the first.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $this->assertNoInnerScroll($file->getPathname());
            }
        }
    }

    public function test_member_menus_fit_short_screens(): void
    {
        $html = $this->actingAs($this->member())->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('max-h-[calc(100dvh-4rem)] overflow-y-auto overscroll-contain border-t', $html);
        $this->assertStringContainsString('max-h-[calc(100dvh-5rem)] w-56 overflow-y-auto', $html);
    }

    private function assertNoInnerScroll(string $file): void
    {
        $source = file_get_contents($file);
        preg_match_all('/<x-ui\.modal\b.*?<\/x-ui\.modal>/s', $source, $modals);
        foreach ($modals[0] as $modal) {
            $this->assertDoesNotMatchRegularExpression('/max-h-\[?\d+(vh|dvh)|overflow-y-(auto|scroll)/', $modal, basename($file).' has a scroll box inside a modal');
        }
    }
}
