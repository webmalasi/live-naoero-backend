<?php

namespace Tests\Unit;

use App\Services\Content\AdminText;
use PHPUnit\Framework\TestCase;

class AdminTextTest extends TestCase
{
    public function test_text_without_html_is_left_exactly_as_it_is(): void
    {
        $marked = "**Bold** and [contact form](/contact-us)\n\n- one\n- two";

        $this->assertSame($marked, AdminText::marks($marked));
        $this->assertSame($marked, AdminText::plain($marked));
        $this->assertSame('5 * 3 = 15', AdminText::plain('5 * 3 = 15'));
        $this->assertNull(AdminText::plain(null));
    }

    public function test_an_editor_paragraph_becomes_plain_words(): void
    {
        $this->assertSame(
            'Everything you need to know about packing your cargo.',
            AdminText::plain('<p>Everything you need to know about packing your cargo.</p>'),
        );
        $this->assertSame('Majuro', AdminText::plain('<p><span style="color: rgb(1, 33, 105);">Majuro</span></p>'));
        $this->assertSame('Fish & chips', AdminText::plain('<p>Fish&nbsp;&amp;&nbsp;chips</p>'));
    }

    public function test_paragraphs_bold_and_links_become_marks(): void
    {
        $this->assertSame(
            "**Bold** and [link](https://example.com) & more\n\nSecond paragraph",
            AdminText::marks('<p><strong>Bold </strong>and <a href="https://example.com" target="_blank">link</a> &amp; more</p><p>Second paragraph</p>'),
        );
    }

    public function test_editor_lists_become_bulleted_and_numbered_lines(): void
    {
        $bullets = '<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>One</li>'
            .'<li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>Two</li></ol>';
        $numbers = '<ol><li data-list="ordered">First</li><li data-list="ordered">Second</li></ol>';
        $plainList = '<ul><li>Apples</li><li>Pears</li></ul>';

        $this->assertSame("- One\n- Two", AdminText::marks($bullets));
        $this->assertSame("1. First\n2. Second", AdminText::marks($numbers));
        $this->assertSame("- Apples\n- Pears", AdminText::marks($plainList));
    }

    public function test_a_heading_becomes_a_bold_line_of_its_own(): void
    {
        $this->assertSame(
            "**1. Introduction**\n\nWho we are",
            AdminText::marks('<h2>1. <strong>Introduction</strong></h2><p>Who we are</p>'),
        );
    }

    public function test_plain_takes_out_the_marks_the_html_carried(): void
    {
        $this->assertSame(
            'Hello there, italic',
            AdminText::plain('<p><strong>Hello</strong> <a href="/a">there</a>, <em>italic</em></p>'),
        );
    }
}
