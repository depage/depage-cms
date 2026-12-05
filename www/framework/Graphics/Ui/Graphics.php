<?php
/**
 * @file    framework/Graphics/Ui/Graphics.php
 * @brief   Interface for accessing graphics via URI
 *
 * This class lives in the depage-cms framework, not in the depage/graphics
 * package: it extends \Depage\Depage\Ui\Base, which is part of the cms
 * bootstrap and not available to installed packages. The namespace is kept so
 * that the "handler" entries in the configuration keep working.
 *
 * Note that the package does ship a Ui/Graphics.php of its own, and composer
 * maps the Depage\Graphics\ prefix to it. Since www/index.php loads
 * vendor/autoload.php before framework/Depage/Runner.php registers the
 * framework autoloader, composer would win and this file would never be
 * reached. The "autoload.classmap" entry in composer.json is what makes the
 * framework copy authoritative; keep the two in sync.
 *
 * @author  Frank Hellenkamp <jonas@depage.net>
 * @author  Sebastian Reinhold <sebastian@bitbernd.de>
 **/
namespace Depage\Graphics\Ui;
/**
 * @brief Interface for accessing graphics via URI
 *
 * Translates request to graphics actions.
 **/
class Graphics extends \Depage\Depage\Ui\Base
{
    /**
     * @brief Default options array for graphics factory
     **/
    public $defaults = array(
        'extension'     => 'gd',
        'executable'    => '',
        'background'    => 'transparent',
    );

    // }}}
    // {{{ notfound()
    public function notfound($function = "")
    {
        $imgurl = new \Depage\Graphics\Imgurl($this->options);
        $imgurl->render()->display();
    }
    // }}}
    // {{{ send_time()
    /**
     * @brief Override depage_ui method
     *
     * @param       $time
     * @return void
     **/
    protected function send_time($time) {}
    // }}}
}
/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
