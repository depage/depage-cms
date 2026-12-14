<?php

namespace Depage\Cms\Api\Tests;

use Depage\Cms\Api\Json;

/**
 * A concrete json api for the test. The class is abstract and its constructor
 * is protected and wires up the database and the auth, so the test builds an
 * instance of this subclass without the constructor.
 */
class JsonApiStub extends Json
{
}

/**
 * the json api base class carries the logic every json endpoint inherits: the
 * parameter parsing that reads the json body with a form encoded fallback, and
 * the error responses. the individual endpoints delegate to database-backed
 * services, so only this shared logic is tested here; the endpoints themselves
 * are covered when their functionality is exercised.
 *
 * the class is abstract and its constructor wires up the database and the
 * auth, so the test builds a minimal concrete subclass without the constructor
 * and tests the shared methods directly.
 */
class JsonTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeApi()
    /**
     * builds a concrete json api without the constructor
     *
     * @return \Depage\Cms\Api\Json
     */
    protected function makeApi()
    {
        // the constructor is protected and wires up the database and the
        // auth, so the instance is built without it; the tested methods do
        // not need the collaborators
        $reflector = new \ReflectionClass(JsonApiStub::class);

        return $reflector->newInstanceWithoutConstructor();
    }
    // }}}

    // {{{ test getParam reads from the json params
    public function testGetParamReadsFromTheJsonParams()
    {
        $api = $this->makeApi();
        $params = json_decode('{"url": "/t/a13.html", "count": 5}');

        $this->assertSame("/t/a13.html", $this->callGetParam($api, $params, "url"));
        $this->assertSame(5, $this->callGetParam($api, $params, "count"));
    }
    // }}}
    // {{{ test getParam falls back to the post data
    public function testGetParamFallsBackToThePostData()
    {
        $api = $this->makeApi();
        $_POST["url"] = "/from/post.html";

        try {
            // an empty json body decodes to null, so the post data is used
            $this->assertSame("/from/post.html", $this->callGetParam($api, null, "url"));
        } finally {
            unset($_POST["url"]);
        }
    }
    // }}}
    // {{{ test getParam returns the default for a missing param
    public function testGetParamReturnsTheDefaultForAMissingParam()
    {
        $api = $this->makeApi();
        $params = json_decode('{"other": "value"}');

        $this->assertSame("fallback", $this->callGetParam($api, $params, "missing", "fallback"));
    }
    // }}}
    // {{{ test notfound returns the error response
    public function testNotfoundReturnsTheErrorResponse()
    {
        $api = $this->makeApi();

        $result = $api->notfound("some/function");

        $this->assertFalse($result["success"]);
        $this->assertSame("not found", $result["error"]);
        $this->assertSame("some/function", $result["message"]);
    }
    // }}}
    // {{{ test notallowed returns the error response
    public function testNotallowedReturnsTheErrorResponse()
    {
        $api = $this->makeApi();

        $result = $api->notallowed("you shall not pass");

        $this->assertFalse($result["success"]);
        $this->assertSame("not allowd", $result["error"]);
        $this->assertSame("you shall not pass", $result["message"]);
    }
    // }}}
    // {{{ test error returns the error response
    public function testErrorReturnsTheErrorResponse()
    {
        $api = $this->makeApi();

        $result = $api->error("something broke", "development");

        $this->assertFalse($result["success"]);
        $this->assertSame("something broke", $result["message"]);
    }
    // }}}

    // {{{ callGetParam()
    /**
     * calls the protected getParam() on the given api
     *
     * @param \Depage\Cms\Api\Json $api
     * @param mixed $params
     * @param string $name
     * @param mixed $default
     *
     * @return mixed
     */
    protected function callGetParam($api, $params, $name, $default = null)
    {
        $method = new \ReflectionMethod($api, "getParam");

        return $method->invoke($api, $params, $name, $default);
    }
    // }}}
}