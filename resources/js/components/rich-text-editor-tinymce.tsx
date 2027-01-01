import '@/lib/tinymce';
import { useRef } from 'react';
import { Editor } from '@tinymce/tinymce-react';
import { cn } from '@/lib/utils';
import type { RichTextEditorProps } from './rich-text-editor';

/**
 * The TinyMCE editor itself. Load it through `rich-text-editor.tsx`, which
 * imports this file only in the browser, so TinyMCE stays out of the main
 * bundle and out of server-side rendering.
 */
export default function RichTextEditorTinymce({ 
  value, 
  onChange,
  placeholder = 'Enter content here...',
  className = ''
}: Readonly<RichTextEditorProps>) {
  const editorRef = useRef<any>(null);

  return (
    <div className={cn('border rounded-lg overflow-hidden', className)}>
      <Editor
        licenseKey="gpl"
        onInit={(_evt, editor) => editorRef.current = editor}
        value={value}
        onEditorChange={(newValue) => onChange(newValue)}
        init={{
          height: 600,
          menubar: 'edit view insert format tools table',
          plugins: [
            'advlist', 'autolink', 'lists', 'link', 'image', 'charmap',
            'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
            'insertdatetime', 'media', 'table', 'help', 'wordcount', 'emoticons'
          ],
          toolbar: 'undo redo | blocks fontsize | ' +
            'bold italic underline strikethrough | forecolor backcolor | ' +
            'alignleft aligncenter alignright alignjustify | ' +
            'bullist numlist outdent indent | link image table | ' +
            'code fullscreen | removeformat help',
          font_size_formats: '8pt 10pt 12pt 14pt 16pt 18pt 24pt 36pt 48pt',
          content_style: `
            body { 
              font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; 
              font-size: 14px;
              line-height: 1.6;
              padding: 1rem;
            }
          `,
          placeholder: placeholder,
          // CRITICAL: Preserve all HTML for email templates
          valid_elements: '*[*]',
          valid_children: '+body[style]',
          extended_valid_elements: '*[*]',
          custom_elements: '*',
          verify_html: false,
          cleanup: false,
          convert_urls: false,
          remove_trailing_brs: false,
          entity_encoding: 'raw',
          // Protect inline styles and special tags
          protect: [
            /<style[\s\S]*?<\/style>/gi,
            /<!--[\s\S]*?-->/gi,
          ],
          keep_styles: true,
          // Skin and styling
          skin: 'oxide',
          content_css: 'default',
          // Preserve formatting
          paste_merge_formats: true,
          // Hide Tiny's "Get all features" upgrade button
          promotion: false,
        }}
      />
    </div>
  );
}
