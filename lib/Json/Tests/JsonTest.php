<?php

namespace Depage\Json\Tests;

use Depage\Json\Json;

/**
 * the json response wraps a json_encode compatible value and renders it as the
 * response body. json_encode returns false for invalid utf-8 or non-finite
 * numbers, and an empty response would only surface as an opaque parse error
 * in the browser, so the class sends a valid error document instead.
 */
class JsonTest extends \PHPUnit\Framework\TestCase
{
    // {{{ test a plain value is encoded
    public function testAPlainValueIsEncoded()
    {
        $json = new Json(["status" => true, "data" => [1, 2, 3]]);

        $this->assertSame('{"status":true,"data":[1,2,3]}', (string) $json);
    }
    // }}}
    // {{{ test the encode params are passed through
    public function testTheEncodeParamsArePassedThrough()
    {
        $json = new Json(["a" => "b"], \JSON_PRETTY_PRINT);

        $this->assertStringContainsString("\n", (string) $json);
    }
    // }}}
    // {{{ test a non finite number is answered with an error document
    public function testANonFiniteNumberIsAnsweredWithAnErrorDocument()
    {
        $json = new Json(["value" => \INF]);

        $out = (string) $json;

        $this->assertStringContainsString('"status":false', $out);
        $this->assertStringContainsString("could not encode json", $out);
        $this->assertStringContainsString("cannot be JSON encoded", $out);
    }
    // }}}
    // {{{ test invalid utf-8 is answered with an error document
    public function testInvalidUtf8IsAnsweredWithAnErrorDocument()
    {
        $json = new Json(["value" => "\xB1\x31"]);

        $out = (string) $json;

        $this->assertStringContainsString('"status":false', $out);
        $this->assertStringContainsString("could not encode json", $out);
    }
    // }}}
}