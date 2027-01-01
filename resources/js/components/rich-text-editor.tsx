import { useEffect, useState, type ComponentType } from 'react';
import { cn } from '@/lib/utils';

export interface RichTextEditorProps {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  className?: string;
}

let loadedEditor: ComponentType<RichTextEditorProps> | null = null;

/**
 * Rich text editor (TinyMCE). TinyMCE is about 1 MB, so it is downloaded the
 * first time an editor is shown, in the browser only, and reused after that.
 */
export default function RichTextEditor(props: Readonly<RichTextEditorProps>) {
  const [Editor, setEditor] = useState(() => loadedEditor);

  useEffect(() => {
    if (Editor) return;
    let active = true;
    import('./rich-text-editor-tinymce').then((module) => {
      loadedEditor = module.default;
      if (active) setEditor(() => module.default);
    });
    return () => {
      active = false;
    };
  }, [Editor]);

  if (!Editor) {
    return (
      <div
        className={cn('border rounded-lg bg-muted/30 animate-pulse', props.className)}
        style={{ height: 600 }}
        aria-busy="true"
      />
    );
  }

  return <Editor {...props} />;
}
