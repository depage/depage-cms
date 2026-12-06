<!DOCTYPE html>
<html <?php self::attr("lang", DEPAGE_LANG); ?>>
    <head>
        <title><?php
            if ($this->subtitle != null) {
                self::t($this->subtitle . " / ");
            }
            self::t($this->title);
        ?></title>

        <base href="<?php self::base(); ?>">

        <script type="module" src="assets/js/interface.js?<?php echo(date("YmdHis", filemtime(__DIR__ . "/../../../public/assets/js/interface.js"))); ?>"></script>
        <link rel="stylesheet" type="text/css" href="assets/css/interface.css?<?php echo(date("YmdHis", filemtime(__DIR__ . "/../../../public/assets/css/interface.css"))); ?>">
        <meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1.0, maximum-scale=1.0">
        <link rel="shortcut icon" type="image/vnd.microsoft.icon" href="assets/images/favicon.ico">
        <link rel="icon" type="image/png" href="assets/images/favicon.png">
    </head>
    <body>
        <?php self::e($this->content); ?>
    </body>
</html>
<?php // vim:set ft=php sw=4 sts=4 fdm=marker et :
