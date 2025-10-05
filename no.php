<?PHP

/*
 * no.php (c) 2016, 2017 Michael Franzl
 * 
 * Permission is hereby granted, free of charge, to any person obtaining
 * a copy of this software and associated documentation files (the "Software"),
 * to deal in the Software without restriction, including without limitation
 * the rights to use, copy, modify, merge, publish, distribute, sublicense,
 * and/or sell copies of the Software, and to permit persons to whom the
 * Software is furnished to do so, subject to the following conditions:
 * 
 * The above copyright notice and this permission notice shall be included
 * in all copies or substantial portions of the Software.
 * 
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND,
 * EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
 * MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT.
 * IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY
 * CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT,
 * TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE
 * SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 */

/*
  usage1: full url accelarate
  https://somehost/no.php?dst=https://someurl

  todo:
  usage2: forward to some http port at 127.0.0.1:port
  https://somehost/no.php?port=1234&dst=/uri/path
  will request http://localhost:1234/uri/path
*/


$backend_url = "https://myapp.backend.com:3000/";
$backend_url = "http://127.0.0.1:3000/";
$backend_info = parse_url($backend_url);
$host = $_SERVER['HTTP_HOST'];
$request_uri = $_SERVER['REQUEST_URI'];
$uri_rel = "subdir/no.php"; # URI to this file relative to public_html

$request_includes_nophp_uri = true;
if ( $request_includes_nophp_uri == false) {
    $request_uri = str_replace( $uri_rel, "/", $request_uri );
}

$is_ruby_on_rails = false;
if ( $is_ruby_on_rails == true) {
    # You have to understand the Ruby on Rails Asset pipeline to understand this.
    $request_uri = str_replace( "$uri_rel/assets", "/assets", $request_uri );
}

// echo $_SERVER['QUERY_STRING'] . "\n";
$url = $backend_url . $request_uri;
// $url = $url . $_SERVER['QUERY_STRING'] ;
// echo $backend_url . $_SERVER['QUERY_STRING'] . "\n";
$url4portfwd  = $backend_url . $_SERVER['QUERY_STRING'];
$url4simpacc = $_GET['dst'];
$url = $url4simpacc;

function getRequestHeaders($multipart_delimiter=NULL) {
    $headers = array();
    foreach($_SERVER as $key => $value) {
        if(preg_match("/^HTTP/", $key)) { # only keep HTTP headers
            if(preg_match("/^HTTP_HOST/", $key) == 0 && # let curl set the actual host/proxy
            preg_match("/^HTTP_ORIGIN/", $key) == 0 &&
            preg_match("/^HTTP_CONTENT_LEN/", $key) == 0 && # let curl set the actual content length
            preg_match("/^HTTPS/", $key) == 0
            ) {
                $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                if ($key)
                    array_push($headers, "$key: $value");
            }
        } elseif (preg_match("/^CONTENT_TYPE/", $key)) {

            $key = "Content-Type";

            if(preg_match("/^multipart/", strtolower($value)) && $multipart_delimiter) {
                $value = "multipart/form-data; boundary=" . $multipart_delimiter;
                array_push($headers, "$key: $value");
            }
            else if(preg_match("/^application\/json/", strtolower($value))) {
                // Handle application/json
                array_push($headers, "$key: $value");
            }
        }
    }
    return $headers;
}

function build_domain_regex($hostname)
{
	$names = explode('.', $hostname); //assumes main domain is the TLD
	$regex = "";
	for ($i= 0; $i < count ($names)-2; $i++)
	{
		$regex .= '['.$names[$i].'.]?';
	}
	$main_domain = $names[count($names)-2] .".". $names[count($names)-1];
	$regex .= $main_domain;
	return $regex;
}
  
function build_multipart_data_files($delimiter, $fields, $files) {
    # Inspiration from: https://gist.github.com/maxivak/18fcac476a2f4ea02e5f80b303811d5f :)
    $data = '';
    $eol = "\r\n";
  
    foreach ($fields as $name => $content) {
        $data .= "--" . $delimiter . $eol
            . 'Content-Disposition: form-data; name="' . $name . "\"".$eol.$eol
            . $content . $eol;
    }
  
    foreach ($files as $name => $content) {
        $data .= "--" . $delimiter . $eol
            . 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $name . '"' . $eol
            . 'Content-Transfer-Encoding: binary'.$eol
            ;
        $data .= $eol;
        $data .= $content . $eol;
    }
    $data .= "--" . $delimiter . "--".$eol;

    return $data;
}


// echo $url; exit();

$curl = curl_init( $url );
curl_setopt( $curl, CURLOPT_HTTPHEADER, getRequestHeaders() );
curl_setopt( $curl, CURLOPT_FOLLOWLOCATION, true ); # follow redirects
curl_setopt( $curl, CURLOPT_HEADER, true ); # include the headers in the output
curl_setopt( $curl, CURLOPT_RETURNTRANSFER, true ); # return output as string

if ( strtolower($_SERVER['REQUEST_METHOD']) == 'post' ) {
    curl_setopt( $curl, CURLOPT_POST, true );
    $post_data = file_get_contents("php://input");

    if (preg_match("/^multipart/", strtolower($_SERVER['CONTENT_TYPE']))) {
        $delimiter = '-------------' . uniqid();
        $post_data = build_multipart_data_files($delimiter, $_POST, $_FILES);
        curl_setopt( $curl, CURLOPT_HTTPHEADER, getRequestHeaders($delimiter) );
    }

    curl_setopt( $curl, CURLOPT_POSTFIELDS, $post_data );
}
  
$contents_with_header = curl_exec( $curl ); # reverse proxy. the actual request to the backend server.
$curlinfo = curl_getinfo($curl);
$eno = curl_errno($curl);
$emsg = curl_error($curl);
curl_close( $curl ); # curl is done now
if ($eno != 0) {
		http_response_code(500);
	echo $eno . $emsg . "\n". $contents_with_header; exit($eno);
}

//echo $contents; exit();

$header_text = substr($contents_with_header, 0, $curlinfo['header_size']);
$contents = substr($contents_with_header, $curlinfo['header_size']);
$header_text = preg_replace('/^HTTP\/1.1 3.*(?=HTTP\/1\.1)/sm', '', $header_text); # remove redirection headers
$header_text = preg_replace('/^HTTP\/2 3.*(?=HTTP\/2)/sm', '', $header_text); # remove redirection headers
//list( $header_text, $contents ) = preg_split( '/([\r\n][\r\n])\\1/', $contents, 2 );

$headers_arr = preg_split( '/[\r\n]+/', $header_text ); 
// echo $url.$eno.$emsg; exit();
  
error_reporting(E_ERROR | E_WARNING | E_PARSE);

$idx = 0;
$ccsec = '';
// Propagate headers to response.
foreach ( $headers_arr as $header ) {
//	if (strstr($header, 'HTTP/') == $header) continue;
    if ( !preg_match( '/^Transfer-Encoding:/i', $header ) ) {
        if ( preg_match( '/^Location:/i', $header ) ) {
            # rewrite absolute local redirects to relative ones
            $header = str_replace($backend_url, "/", $header);
        }
        else if ( preg_match( '/^set-cookie:/i', $header ) ) {
			# replace original domain name in Set-Cookie headers with our server's domain
			$domain_regex = build_domain_regex($backend_info['host']);
			$header = preg_replace('/Domain='.$domain_regex.'/', 'Domain='.$host, $header);
		}
      
	// todo maybe too long??? github.com 3700, twitter.com 10000,
	if (strstr($header, 'content-security-policy') == $header) {
		header("content-security-policy: default-src 'none'; base-uri 'self';", false);
		$ccsec = $header;
		continue;
	}
      header( $header, false );
	$idx ++;
//	echo $header."//$idx\n";
//	if ($idx == 12) break;
//	break;
    }
}

//echo $header_text . "///\n";
//header('HTTP/2 200 Ok')

//echo strlen($ccsec) . $ccsec;

//echo strlen($contents);
echo $contents; # return the proxied request result to the browser

?>
