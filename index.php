<?php include('cms.php') ?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html>
<head>
   <title><?php echo $cms->config['site']['name']; ?></title>
   <link rel="stylesheet" href="http://yui.yahooapis.com/2.8.0r4/build/reset-fonts-grids/reset-fonts-grids.css" type="text/css">
   <link rel="stylesheet" href="http://ajax.googleapis.com/ajax/libs/jqueryui/1.8.14/themes/ui-darkness/jquery-ui.css" type="text/css"> 
   <link rel="stylesheet" href="<?php echo $cms->script_path?>/site.css" type="text/css">   
   <script src="http://code.jquery.com/jquery-1.6.2.min.js" type="text/javascript"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jqueryui/1.8.14/jquery-ui.min.js" type="text/javascript"></script>  
   <script src="<?php echo $cms->script_path?>/3rdparty/dragsort/jquery.dragsort-0.3.10.min.js" type="text/javascript"></script>     
   <script src="<?php echo $cms->script_path?>/3rdparty/autogrow/jquery.autogrowtextarea.js" type="text/javascript"></script> 
   <script src="<?php echo $cms->script_path?>/3rdparty/jwplayer/jwplayer.js" type="text/javascript"></script>
    <script src="<?php echo $cms->script_path?>/3rdparty/jwplayer/swfobject.js" type="text/javascript"></script>  
   <script src="<?php echo $cms->script_path?>/site.js" type="text/javascript"></script>
<meta http-equiv="X-UA-Compatible" content="IE=EmulateIE8" />

</head>
<body class="yui-skin-sam">
<div id="custom-doc" class="yui-t7">
   <div id="hd"></div>
   <div id="bd">

	<div class="yui-g">
    
        <?php $cms->echoMenu(); ?>
        <?php if($cms->currentSection=='thoughts') : ?>
           <div id="welcome">
                  <img src="<?php echo $cms->script_path; ?>/img/me.jpg" style="float: left">
                  <?php echo $cms->config['site']['welcome_text'] ?>
           </div>
        <?php endif; ?>
        <div>
            <?php $cms->echoSectionList(); ?>        
        </div>
	</div>

	</div>
   <div id="ft"><hr>
All Works <a rel="license" href="http://creativecommons.org/licenses/by-nc-sa/3.0/"><img alt="Creative Commons License" style="border-width:0" src="http://i.creativecommons.org/l/by-nc-sa/3.0/80x15.png" /></a> <?php echo Date("Y") ?> J.Anderson | Powered by Your Mom</div>
</div>
<?php if($cms->isAdmin) : ?>
<div id="adminbox" ><div class="slide-block"><div class="head">YOUR MOM CMS - GOD MODE</div><div class="block"><div class="c">stuff and junk </div> </div> </div></div>

<?php endif; ?>
<div id="captchaUsernameDialog" title="Authentication">
	<p class="validateTips">Please enter the name you would like to post with, followed by the black characters in the CAPTCHA image.
    You will only need to do this once per session.</p>
    <br>
	<form>
	<fieldset>
		<label for="name">Name</label>
		<input type="text" name="name" id="name" class="text ui-widget-content ui-corner-all" />
		<label for="captcha">  <img id="captchaimg" src="<?php echo $cms->script_path;?>/captcha/"></label>
		<input cols="3" type="text" name="captcha" id="captcha" value="" class="text ui-widget-content ui-corner-all" />        
	</fieldset>
	</form>
</div>
</body>
</html>
