<?php

namespace Depage\Transformer;

/**
 * per-invocation state of one xsl transform
 *
 * a page transform and the subdocument transforms it triggers run inside each
 * other: the page shell calls dp:transformDoc(), which is served through the
 * transformed:// stream, which starts another transform while the outer one is
 * still on the stack. every transform therefore needs its own language, path,
 * subtype and link settings. keeping them on the transformer meant each nested
 * transform had to save and restore the values of the outer one.
 *
 * this object holds that state for a single transform. the outer and the inner
 * transform each get their own instance, so no value can leak from one to the
 * other and nothing has to be reset afterwards.
 */
class TransformContext
{
    // {{{ variables
    /**
     * @brief language of this transform
     **/
    public $lang = "";

    /**
     * @brief subtype ("_" for the page, "nav", "content", … otherwise)
     **/
    public $subtype = "_";

    /**
     * @brief url path of the page that is being transformed
     *
     * empty for subdocuments, which are not rendered against a page url.
     **/
    public $currentPath = "";

    /**
     * @brief whether links are made absolute
     **/
    public $useAbsolutePaths = false;

    /**
     * @brief whether links keep the base url
     **/
    public $useBaseUrl = false;
    // }}}
    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param string $subtype
     * @param string $lang
     * @param string $currentPath
     **/
    public function __construct($subtype, $lang, $currentPath = "")
    {
        $this->subtype = $subtype;
        $this->lang = $lang;
        $this->currentPath = $currentPath;
    }
    // }}}
}
