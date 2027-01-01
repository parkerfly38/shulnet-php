/**
 * TinyMCE, bundled by Vite from node_modules under its GPL licence.
 *
 * Importing this module sets window.tinymce, which @tinymce/tinymce-react
 * uses instead of loading a script from /tinymce. Only the parts the editor
 * uses are imported; a plugin added to the editor's `plugins` list must also
 * be imported here (with any resource file it needs), or TinyMCE will try to
 * fetch it from a URL that doesn't exist.
 *
 * Upgrading TinyMCE is `npm update tinymce` and a build.
 */
import 'tinymce/tinymce';
import 'tinymce/models/dom/model';
import 'tinymce/themes/silver';
import 'tinymce/icons/default';

// Skin and content CSS, registered so the `oxide` skin and `default`
// content_css settings resolve without network requests.
import 'tinymce/skins/ui/oxide/skin.js';
import 'tinymce/skins/ui/oxide/content.js';
import 'tinymce/skins/content/default/content.js';

import 'tinymce/plugins/advlist';
import 'tinymce/plugins/anchor';
import 'tinymce/plugins/autolink';
import 'tinymce/plugins/charmap';
import 'tinymce/plugins/code';
import 'tinymce/plugins/emoticons';
import 'tinymce/plugins/emoticons/js/emojis';
import 'tinymce/plugins/fullscreen';
import 'tinymce/plugins/help';
import 'tinymce/plugins/help/js/i18n/keynav/en';
import 'tinymce/plugins/image';
import 'tinymce/plugins/insertdatetime';
import 'tinymce/plugins/link';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/media';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/table';
import 'tinymce/plugins/visualblocks';
import 'tinymce/plugins/wordcount';
