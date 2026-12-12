<?php
/**
 * @file    Project.php
 *
 * description
 *
 * copyright (c) 2020 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cms\Api;

/**
 * @brief Project
 * Class Project
 */
class Project extends Json
{
    protected $autoEnforceAuth = true;

    // {{{ pageId()
    /**
     * @brief pageId
     *
     * @return object
     **/
    public function pageId()
    {
        // the interface sends the url as json body, form encoded posts are
        // still accepted as fallback
        $params = $this->parseJsonParams();
        $url = (string) $this->getParam($params, "url", "");

        $retVal = [
            'success' => false,
        ];
        if (!empty($url)) {
            $xmlGetter = $this->project->getXmlGetter();

            $transformer = \Depage\Transformer\Transformer::factory("dev", $xmlGetter, $this->project, "html");
            $transformer->routeHtmlThroughPhp = true;
            list($retVal['pageId'],, $retVal['urlPath']) = $transformer->getPageIdFor($url);

            $retVal['success'] = !empty($retVal['pageId']);
        }

        return $retVal;
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :

