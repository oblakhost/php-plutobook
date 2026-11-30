--TEST--
Without fonts, loading warns once per process and every load reports no-fonts
--ENV--
FONTCONFIG_FILE={PWD}/../fixtures/fonts/none.conf
--FILE--
<?php
use PlutoBook\Document;
$doc = new Document();
$doc->loadHtml('<p>Invoice 42</p>');
var_dump($doc->getResourceErrors());
$doc->toPdf();
var_dump(count($doc->getResourceErrors()));
// The warning is shown once per process; each document keeps its own record.
$doc->loadHtml('<p>Invoice 43</p>');
$other = new Document();
$other->loadHtml('<p>Invoice 44</p>');
var_dump(array_column($doc->getResourceErrors(), 'reason'));
var_dump(array_column($other->getResourceErrors(), 'reason'));
?>
--EXPECTF--
Warning: PlutoBook\Document::loadHtml(): No fonts were found, so text will be missing from the PDF unless a web font covers it. Install Fontconfig and a font package such as DejaVu in %s on line %d
array(1) {
  [0]=>
  array(3) {
    ["url"]=>
    string(0) ""
    ["reason"]=>
    string(8) "no-fonts"
    ["detail"]=>
    string(19) "no fonts were found"
  }
}
int(1)
array(1) {
  [0]=>
  string(8) "no-fonts"
}
array(1) {
  [0]=>
  string(8) "no-fonts"
}
