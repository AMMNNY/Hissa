import { useAction } from '../hooks/useAction';
import { Feedback } from './Workspace';

const extensions = { 'application/pdf': 'pdf', 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' };

export default function PrivateFile({ load, name, children = 'Download' }) {
  const action = useAction();

  async function download() {
    await action.run(async () => {
      const file = await load();
      const url = URL.createObjectURL(file);
      const link = document.createElement('a');
      link.href = url;
      link.download = name + '.' + (extensions[file.type] || 'bin');
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
  }

  return (
    <div className="file-action">
      <button type="button" className="btn btn--secondary btn--sm" onClick={download} disabled={action.busy}>
        {action.busy ? 'Downloading…' : children}
      </button>
      <Feedback error={action.error} />
    </div>
  );
}
