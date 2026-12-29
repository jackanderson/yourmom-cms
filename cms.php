<?php
// Your Mom CMS v1.0
// By Jack Anderson
   class cms
   {
        public $config=array();
        private $sections=array();
        private $menu=array();
        public $currentSection;
        public $crumb;
        public $script_path;
        public $uri_path;
        public $uri_file;
        public $hostname;
        public $util;
        public $isAdmin=false;
        public $isAuthed=false;
        public $authtest='';
        public $mainSection="thoughts";
        public $username;
        private $methods=array();
        public function __construct()
        {
              header("X-Powered-By: Your Mom");
              if(preg_match('/(?i)msie [1-6]/',$_SERVER['HTTP_USER_AGENT'])) {
                 echo "<html><head></head><body>Sorry.. This site does not support browsers that are as old as yours. Get with the times. </body></html>";
                 exit();
              }
              $this->util=new cmsUtil();
              if(strpos($_SERVER['REQUEST_URI'],'.')===false) $this->uri_path=$_SERVER['REQUEST_URI'];
              else {
                  $this->uri_path=dirname($_SERVER['REQUEST_URI']);
                  $this->uri_file=urldecode(basename($_SERVER['REQUEST_URI']));
                  if(($pos=strpos($this->uri_file,'?'))!==false) $this->uri_file=substr($this->uri_file,0,$pos);
              }
              if(($pos=strpos($this->uri_path,'?'))!==false) $this->uri_path=substr($this->uri_path,0,$pos);
              $this->script_path=str_replace(chr(92), '/', dirname($_SERVER['SCRIPT_NAME']));
              if($this->script_path[strlen($this->script_path)-1]=='/') $this->script_path=substr($this->script_path,0,-1);
              if($this->uri_path[strlen($this->uri_path)-1]=='/') $this->uri_path=substr($this->uri_path,0,-1);
              $this->hostname=$_SERVER['HTTP_HOST'];
              $this->uri_path=str_replace('//','/',$this->uri_path);
              $start=0;
              $end=0;
              if(!empty($_REQUEST['start']) && is_numeric($_REQUEST['start'])) $start=$_REQUEST['start'];
              if(!empty($_REQUEST['end']) && is_numeric($_REQUEST['end'])) $end=$_REQUEST['end'];
              $this->crumb=explode('/',str_replace($this->script_path,'',$this->uri_path));
              $this->loadConfig();
              $this->isAdmin=$this->checkAdmin();
              $this->isAuthed=$this->checkAuth();
              if(isset($_COOKIE['username'])) $this->username=$_COOKIE['username'];
              $this->populateMethods();
              $this->findSections();
              if($this->currentSection=='captcha'){ $this->util->doCaptcha($this->config['site']['cryptpass']);  exit();}
              $this->processMethods();
              $this->buildMenu();
             if($this->currentSection=='auth')
             {
                  print($this->isAuthed?'success':'fail');
                  exit();
             }
              if(!isset($this->sections[$this->currentSection]) && $this->currentSection!='admin' ) $this->redirect($this->mainSection);
              if($this->uri_file){ $this->outputSectionFile($this->currentSection,$this->uri_file,$start,$end); exit();}
        }
        private function checkAdmin()
        {
            if(!empty($_COOKIE['admin']) && $_COOKIE['admin']==md5($this->config['site']['adminpass']))
            {
               return true;
            }
            return false;
        }
        private function checkAuth()
        {
               if(isset($_COOKIE['captcha_current']) && isset($_COOKIE['captcha_response']))
               {
                  $crypted=crypt($_COOKIE['captcha_response'],$this->config['site']['cryptpass']);
                  if($_COOKIE['captcha_current']==$crypted) return true;
               }
               return false;
        }
        private function loadConfig($filename="config.ini")
        {
            $this->config=parse_ini_file($filename,true);
        }
        private function processMethods()
        {
             $exit=false;
             foreach($this->methods as $m)
             {
                if(isset($_REQUEST[$m]))
                {
                   $func='_'.$m;
                   $this->$func($_REQUEST[$m]);
                   $exit=true;
                }
             }
             if($exit) exit();
        }
        private function populateMethods()
        {
            $meth=get_class_methods('cms');
            foreach($meth as $m)
            {
                if($m[0]=='_' && $m[1]!='_')
                {
                   $this->methods[]=substr($m,1);
                }
            }
        }
        public function readMeta($path)
        {
           $arr=array();
           $path=realpath($path);
           $filesize=filesize($path);
           $filemtime=filemtime($path);
           if(file_exists($path.'.meta'))
           {
              $arr=parse_ini_file(realpath($path.'.meta'),true);
              if(isset($arr['comments'])) $arr['num_comments']=count($arr['comments']);
              else $arr['num_comments']=0;
           }
           $pi=pathinfo($path);
           $arr['filename']=$pi['basename'];
           $arr['filesize']=$filesize;
           $arr['filemtime']=$filemtime;
           if(empty($arr['timestamp'])) $arr['timestamp']=$filemtime;
           $arr['timestamp_human']=$this->util->formatDuration(time()-$filemtime);
           if(empty($arr['title'])) $arr['title']="";
           return $arr;
        }
        public function writeMeta($filename,$arr)
        {
             $path=$filename.'.meta';
             $this->util->write_php_ini($arr,$path);
        }
        public function readSection($section='')
        {
             if(!$section || !isset($this->sections[$section])) return array();
             $sarr=$this->sections[$section];
             $ret=array();
             $d=scandir($sarr['path']);
             foreach($d as $f)
             {
                if($f[0]=='.') continue;
                if(is_dir($sarr['path'].$f)) continue;
                $pi=pathinfo($sarr['path'].$f);
                if($pi['extension']=="meta" || $pi['extension']=='ini') continue;
                $farr=array();
                $farr['pathinfo']=$pi;
                $ret[$f]=$farr;
                $ret[$f]['meta']=$this->readMeta($sarr['path'].$f);
                $ret[$f]['modtime']=$ret[$f]['meta']['filemtime'];
                if(!empty($ret[$f]['meta']['order'])) $ret[$f]['order']=$ret[$f]['meta']['order'];
                else  $ret[$f]['order']=$ret[$f]['meta']['filemtime'];
             }
             $this->util->sort_on_field($ret,'order','DESC');
             $this->sections[$section]['files']=$ret;
             return $ret;
        }
        private function findSections($path='./')
        {
            $dir=scandir($path);
            $prefix=$this->config['content']['prefix'];
            $cnt=100;
            foreach($dir as $d)
            {
                if(is_dir($path.$d) && substr($d,0,strlen($prefix))==$prefix) {
                    $ini=array();
                    if(file_exists($path.$d.'/'.'section.ini'))
                    {
                        $ini=parse_ini_file($path.$d.'/'.'section.ini');
                        $ini['path']=$path.$d.'/';
                        $this->sections[substr($d,strlen($prefix))]=$ini;
                    }
                    else
                    {
                       $this->sections[substr($d,strlen($prefix))]=array('path'=>$path.$d.'/');
                    }
                    if(isset($this->sections[substr($d,strlen($prefix))]['order'])) $cnt=$this->sections[substr($d,strlen($prefix))]['order']+1;
                    else  $this->sections[substr($d,strlen($prefix))]['order']=$cnt;
                    $cnt++;
                }
            }
            $this->util->sortByOrder($this->sections);
            if(!empty($this->crumb[0])){
                 $this->currentSection=$this->crumb[0];
            }
            else if(!empty($this->crumb[1])) {
                 $this->currentSection=$this->crumb[1];
            }
            return($this->sections);
        }
        public function redirect($url='')
        {
            if($url[0]=='/')
            {
                $loc="http://$this->hostname$this->script_path".$url;
            }
            else if(substr($url,0,7)=='http://')
            {
                $loc=$url;
            }
            else if($this->uri_path)
            {
                $loc="http://$this->hostname$this->script_path/".$url;
            }
            else
                $loc="http://$this->hostname/".$url;
          header("location: $loc");
          print('redirecting to: '.$loc);
          exit();
        }
        private function buildMenu()
        {
               foreach($this->sections as $n=>$v)
               {
                   $menu=array('href'=>'http://'.$_SERVER['HTTP_HOST'].$this->script_path.'/'.$n,'title'=>'','name'=>ucwords($n));
                   if(!empty($v['name'])) $menu['name']=$v['name'];
                   if(!empty($v['title']))  $menu['title']=$v['title'];
                   $this->menu[$n]=$menu;
               }
        }
        public function outputSectionFile($section,$filename,$start=0,$end=0,$sendContentType=true)
        {
              $f=$this->sections[$section]['path'].'/'.$filename;
              $pi=pathinfo($f);
              if(($pi['extension']=='jpg' || $pi['extension']=='png' || $pi['extension']=='gif') && !empty($_REQUEST['height']) && !empty($_REQUEST['width']))
              {
                     $f=$this->util->croppedThumbnail($f, $_REQUEST['width'], $_REQUEST['height']);
              }
              $mime=$this->util->get_mime_type($filename);
              if($sendContentType && $mime) header('Content-Type: ' . $mime);
              $fp=fopen($f,'rb');
              if($fp===false) die("error opening file: $f");
              if($start) fseek($fp,$start);
              while(!feof($fp))
              {
                  $content=fread($fp,8192);
                  if($content===false) break;
                  $loc=ftell($fp);
                  if($end && $loc>=$end) $content=substr($content,0,-($loc-$end));
                  echo $content;
                  flush();
              }
              fclose($fp);
        }
        public function echoMenu() {
               $output='<ul id="mainmenu">';
               $cnt=count($this->menu);
               $last=false;
               foreach($this->menu as $n=>$v)
               {
                    $cnt--;
                    if($cnt<=0) $last=true;
                    $output.='<li id="mainmenuitem">';
                    $output.="<a href=\"$v[href]\" " . ($last?'class="last" ':'') ."> $v[name] </a>";
                    $output.='</li>';
               }
               $output.='</ul>';
               echo $output;
               return $output;
        }
        public function echoAdminSection()
        {
            if($this->isAdmin)
            {
                 print('<a href="?adminLogout&redirect[url]=admin">Logout as admin</a>');
            }
            else
              print("<form><label for=\"adminpass\">Admin Password:</label><input type=\"password\" name=\"adminLogin[password]\"></input><input type=\"hidden\" name=\"redirect[url]\" value=\"admin\"></input></form>");
        }
        public function echoSectionList($section='')
        {
             if(!$section) $section=$this->currentSection;
             if($section=='admin')
             {
                 $this->echoAdminSection();
                 return;
             }
             $sarr=$this->sections[$section];
             $files=$this->readSection($section);
             print("<h1>".ucwords($section)."</h1>\n");
             print('<div id="authInfo"></div>');
             print('<ul id="sectionContent">');
             $odd=0;
             foreach($files as $n=>$v)
             {
                 $class=$odd?"odd":"even";
                 $class.=" sectionItem";
                 $odd^=1;
                 $canComment=true;
                 $href_filename_encoded='http://'.$_SERVER['HTTP_HOST'].$this->script_path.'/'.$section.'/'.urlencode($n);
                 $href=urlencode('http://'.$_SERVER['HTTP_HOST'].$this->script_path.'/'.$section.'/'.$n);
                 $hrefdecoded=urldecode($href);
                 $title=$v['meta']['title']?$v['meta']['title']:$n;
                 $v['meta']['type']='unknown';
                  print('<li id="'.$this->util->filenameToSelectorname($n).'" class="'.$class.' '.$this->util->filenameToSelectorname($n) .'">');
                  switch(strtolower($v['pathinfo']['extension']))
                  {
                      case 'post':
                            $v['meta']['type']='post';
                         echo "<span id=\"sectionItemText\">".file_get_contents($sarr['path'].$n)."</span>";
                      break;
                      case 'html':
                          $this->outputSectionFile($section,$n,0,0,false);
                          $v['meta']['type']='html';
                      break;
                      case 'txt':
                            $v['meta']['type']='text';
                         print("<span id=\"sectionItemDirectLink\"><a href=\"$hrefdecoded\">$title</a></span>");
                         if($v['meta']['filesize']>100)
                         {
                            echo "<div id=\"sectionItemText\"><pre>"; $this->outputSectionFile($section,$n,0,100,false);
                            print("</pre><a id=\"more\" href=\"#\" onclick=\"more('".$this->util->filenameToSelectorname($n)."',0,0); return false;\">[MORE]</a></div> ");
                         }
                         else {
                              $this->outputSectionFile($section,$n,0,0,false);
                         }
                      break;
                      case 'jpg':
                      case 'png':
                            $v['meta']['type']='image';
                         print("<span id=\"sectionItemDirectLink\"><a href=\"$hrefdecoded\">$title</a></span>");
                         print("<span id=\"sectionItemImageThumbnail\"><img src=\"$hrefdecoded?height=150&width=200\"/> </span>");                 
                      break;
                      case 'mp3':
                            $v['meta']['type']='audio';
                          $html=<<<EOD
                            <span id="sectionItemDirectLink"><a href="$hrefdecoded">$title</a></span><span id="sectionItemAudioPlayer"><object type="application/x-shockwave-flash" data="http://flash-mp3-player.net/medias/player_mp3_maxi.swf" width="150" height="20">
                            <param name="movie" value="http://flash-mp3-player.net/medias/player_mp3_maxi.swf" />
                            <param name="bgcolor" value="#000000" />
                            <param name="FlashVars" value="mp3=$href" />
                            </object></span>
EOD;
                          echo $html;
                      break;
                      case 'flv':
                      case 'mp4':
                      case 'avi':
                           $videoplayer=<<<EOD
<object classid='clsid:D27CDB6E-AE6D-11cf-96B8-444553540000' width='470' height='320' id='single1' name='single1'>
<param name='movie' value='$this->script_path/3rdparty/jwplayer/player.swf'>
<param name='allowfullscreen' value='true'>
<param name='allowscriptaccess' value='always'>
<param name='wmode' value='transparent'>
<param name='flashvars' value='file=$href_filename_encoded'>
<embed
  id='single2'
  name='single2'
  src='$this->script_path/3rdparty/jwplayer/player.swf'
  width='470'
  height='320'
  bgcolor='#000000'
  allowscriptaccess='always'
  allowfullscreen='true'
  provider='http'
  flashvars='file=$href_filename_encoded'
/>
</object>
EOD;
                           $v['meta']['type']='video';
                           print("<span id=\"sectionItemDirectLink\"><a href=\"$hrefdecoded\">$title</a></span>");
                           print('<div id="sectionItemVideoPlayer">'.$videoplayer.'</div>');
                      break;
                      default:
                         print("<span id=\"sectionItemDirectLink\"><a href=\"$hrefdecoded\">$title</a></span>");
                 }
                 print('<ul class="metadata" id="'.$this->util->filenameToSelectorname($n).'">');
                    foreach($v['meta'] as $mn => $mv)
                    {
                        if(is_array($mv)) continue;
                        echo '<li id="'.$mn.'"> <span id="name">'.$mn.'</span><span id="value">'.htmlspecialchars($mv).'</span></li>';
                    }
                 print('</ul>');
                 print('</li>');
             }
             print('</ul>');
             print('
              <script type="text/javascript">
                 var currentSection="'.$this->currentSection.'";
                 var isAdmin='.($this->isAdmin?'1':'0').';
                 var isAuthed='.($this->isAuthed?'1':'0').';
                 var adminUsername="'.$this->config['site']['adminuser'].'";
                 var username="'.$this->username.'";
              </script>
             ');
        }
        // External Methods (accessible from the browser)
        // --------------------------------------------------------------------------------------
        public function _addComment($arr=array())
        {
           if($this->currentSection && isset($this->sections[$this->currentSection])) $sectionPath=$this->sections[$this->currentSection]['path'];
           else print('unknown section');
           if(!isset($this->uri_file)) { print("Fail\nPlease specify a filename");  return;}
           if(empty($arr['text'])) { print("Fail\nPlease provide text."); return;}
           if(empty($arr['author'])) { print("Fail\nPlease provide author."); return;}
           if(!$this->isAdmin && strtolower(trim($arr['author'])==strtolower(trim($this->config['site']['adminuser']))))
           {
               print("Fail\nCan not post as admin without being the admin.");
               return;
           }
           $filename=$sectionPath.'/'.$this->uri_file;
           if(!file_exists($filename)) print("Fail\nFile does not exist.");
           $meta=$this->readMeta($filename);
           if(!isset($meta['comments'])) $meta['comments']=array();
           $arr['ts']=microtime(true); // timestamp
           $arr['ip']=@$_SERVER[REMOTE_ADDR];   // IP Address of the author
           $meta['comments'][]=implode(array_map(create_function('$key, $value', 'return $key."=".urlencode($value)."&";'), array_keys($arr), array_values($arr)));
           $this->writeMeta($filename,$meta);
           print("Success\nComment added to $filename");
        }
        public function _adminLogin($arr=array())
        {
            if(!isset($this->config['site']['adminpass'])){ print("Fail\nadminpass is not set."); return; }
            if(!isset($arr['password'])){ print("Fail\nPassword required"); return; }
            if($arr['password']==$this->config['site']['adminpass'])
            {
               setCookie('admin',md5($arr['password']));
               print("Success\nYou are logged in as an admin.");
            }
            else print('Fail\nInvalid Password');
        }
        public function _adminLogout($arr=array())
        {
            setcookie ("admin", "", time() - 3600);
            print("Success\nYou have been logged out.");
        }
        public function _getComments($arr=array())
        {
           if($this->currentSection && isset($this->sections[$this->currentSection])) $sectionPath=$this->sections[$this->currentSection]['path'];
           else Die('unknown section');
           if(!isset($this->uri_file)) { print("Fail\nPlease specify a filename"); return;}
           $filename=$sectionPath.'/'.$this->uri_file;
           if(!file_exists($filename)){ print("Fail\nFile does not exist."); return;}
           $meta=$this->readMeta($filename);
           if(!isset($meta['comments'])) $meta['comments']=array();
           foreach($meta['comments'] as $n=>$v)
           {
                $tmp=array();
                parse_str(html_entity_decode($v),$tmp);
                $tmp['ts_human']=$this->util->formatDuration(time()-intval($tmp['ts']));
                $meta['comments'][$n]=$tmp;
           }
           echo @json_encode($meta['comments']);
        }
        public function _redirect($arr=array())
        {
           if(!empty($arr['url'])) $this->redirect($arr['url']);
        }
        
    }
    class cmsUtil
    {
        public function get_mime_type($filename)
        {
          $fileext = substr(strrchr($filename, '.'), 1);
          if (empty($fileext))
              return(false);
          $lines = file("mime.types");
          foreach ($lines as $line) {
              // skip comments
              if (substr($line, 0, 1) == '#')
                  continue;
              $line = str_replace("\t", ' ', $line);
              $line = str_replace(" ", ' ', $line);
              $arr = explode(' ', trim($line));
              // no match to the extension
              if (!in_array($fileext, $arr))
                  continue;
              return($arr[0]);
          }
          // no match at all
          return(false);
        }
        public function sort_on_field(&$objects, $on, $order = 'ASC') {
            uasort($objects, function ($a, $b) use ($on, $order) {
                $result = strcmp((string)$a[$on], (string)$b[$on]);
                return $order === 'DESC' ? -$result : $result;
            });
        }
        public function sortByOrder(&$arr)
        {
           $this->sort_on_field($arr,'order','ASC');
        }
        public function write_php_ini($arr, $file)
        {
            $res = array();
            // write individuals
            foreach($arr as $key =>$val)
            {
                 if(!is_array($val))
                 {
                    $res[] = "$key = ".(is_numeric($val) ? $val : '"'.$val.'"');
                 }
            }
            // write sections
            foreach($arr as $key => $val)
            {
                if(is_array($val))
                {
                    $res[] = "[$key]";
                    foreach($val as $skey => $sval) $res[] = "$skey = ".(is_numeric($sval) ? $sval : '"'.$sval.'"');
                }
            }
            $this->safefilerewrite($file, implode("\r\n", $res));
        }
        function safefilerewrite($fileName, $dataToSave)
        {
;
            if ($fp = fopen($fileName, 'w'))
            {
                $startTime = microtime();
                do {
                   $canWrite = flock($fp, LOCK_EX);
                   if(!$canWrite) usleep(round(rand(0, 100)*1000));
                } while ((!$canWrite)and((microtime()-$startTime) < 1000));
                if ($canWrite)
                {            fwrite($fp, $dataToSave);
                    flock($fp, LOCK_UN);
                }
                fclose($fp);
            }
        }
        public function cleanString($str)
        {
            return(strip_tags($str));
        }
        public function filenameToSelectorname($filename="") {
             return('elem_'.preg_replace('/[^a-z0-9]/i', '', $filename));
        }
        private function generateRandom($length=6)
        {
            $_rand_src = array(
                array(48,57) //digits
                , array(97,122) //lowercase chars
        //        , array(65,90) //uppercase chars
            );
            srand ((double) microtime() * 1000000);
            $random_string = "";
            for($i=0;$i<$length;$i++){
                $i1=rand(0,sizeof($_rand_src)-1);
                $random_string .= chr(rand($_rand_src[$i1][0],$_rand_src[$i1][1]));
            }
            return $random_string;
        }
        public function doCaptcha($salt="1234")
        {

            $im = @imagecreatefromjpeg("img/captcha.jpg");
            $rand = $this->generateRandom(3);
            setCookie('captcha',crypt($rand,$salt),0,'/');
            ImageString($im, 5, 2, 2, $rand[0]." ".$rand[1]." ".$rand[2]." ", ImageColorAllocate ($im, 0, 0, 0));
            $rand = $this->generateRandom(3);
            ImageString($im, 5, 2, 2, " ".$rand[0]." ".$rand[1]." ".$rand[2], ImageColorAllocate ($im, 255, 0, 0));
            header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
            header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
            header("Cache-Control: no-store, no-cache, must-revalidate");
            header("Cache-Control: post-check=0, pre-check=0", false);
            header("Pragma: no-cache");            
            Header ('Content-type: image/jpeg');
            imagejpeg($im,NULL,100);
            ImageDestroy($im);
            exit();
        }
        public function formatDuration($seconds,$depth=1) {
            $periods = array(
                'centuries' => 3155692600,
                'decades' => 315569260,
                'years' => 31556926,
                'months' => 2629743,
                'weeks' => 604800,
                'days' => 86400,
                'hours' => 3600,
                'minutes' => 60,
                'seconds' => 1
            );
            $durations = array();
            foreach ($periods as $period => $seconds_in_period) {
                if ($seconds >= $seconds_in_period) {
                    $durations[$period] = floor($seconds / $seconds_in_period);
                    $seconds -= $durations[$period] * $seconds_in_period;
                }
            }
            $ret='';
            $i=0;
            foreach($durations as $n=>$v){
                if($v==1) $n=substr($n,0,-1);
                $ret.="$v $n ";
                $i++;
                if($i>=$depth) break;
            }
            return trim($ret);
        }
        public function croppedThumbnail($imgSrc, $thumbnail_width, $thumbnail_height)
        {
          $pi = pathinfo($imgSrc);
          if(!file_exists($pi['dirname'] . DIRECTORY_SEPARATOR . 'thumbs' )) mkdir($pi['dirname'] . DIRECTORY_SEPARATOR . 'thumbs' );
          $newname = $pi['dirname'] . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR . $pi['filename'] . '-' . $thumbnail_width . 'x' . $thumbnail_height . '.' . $pi['extension'];
          if (file_exists($newname))
              return $newname;
          list($width_orig, $height_orig) = getimagesize($imgSrc);
          switch ($pi['extension']) {
              case 'jpg':
                  $type = 'jpeg';
                  $myImage = imagecreatefromjpeg($imgSrc);
                  break;
              case 'png':
                  $type = 'png';
                  $myImage = imagecreatefrompng($imgSrc);
                  break;
              case 'gif':
                  $type = 'gif';
                  $myImage = imagecreatefromgif($imgSrc);
                  break;
              default:
                  $type = 'jpeg';
                  $myImage = imagecreatefromjpeg($imgSrc);
                  break;
          }
          $ratio_orig = $width_orig / $height_orig;
          if ($thumbnail_width / $thumbnail_height > $ratio_orig) {
              $new_height = $thumbnail_width / $ratio_orig;
              $new_width = $thumbnail_width;
          } else {
              $new_width = $thumbnail_height * $ratio_orig;
              $new_height = $thumbnail_height;
          }
          $x_mid = $new_width / 2;
          $y_mid = $new_height / 2;
          $process = imagecreatetruecolor(round($new_width), round($new_height));
          imagecopyresampled($process, $myImage, 0, 0, 0, 0, $new_width, $new_height, $width_orig, $height_orig);
          $thumb = imagecreatetruecolor($thumbnail_width, $thumbnail_height);
          imagecopyresampled($thumb, $process, 0, 0, ($x_mid - ($thumbnail_width / 2)), ($y_mid - ($thumbnail_height / 2)), $thumbnail_width, $thumbnail_height, $thumbnail_width, $thumbnail_height);
          imagedestroy($process);
          imagedestroy($myImage);
          $mkfunc = 'image' . $type;
          $mkfunc($thumb, $newname);
          return $newname;
        }
    }
    $cms=new cms();
?>
