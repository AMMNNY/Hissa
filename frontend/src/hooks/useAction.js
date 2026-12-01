import { useRef, useState } from 'react';

export function useAction() {
  const pending = useRef(false);
  const [state, setState] = useState({ busy: false, error: null, message: '' });

  async function run(action, message = '') {
    if (pending.current) return false;
    pending.current = true;
    setState({ busy: true, error: null, message: '' });
    try {
      await action();
      setState({ busy: false, error: null, message });
      return true;
    } catch (error) {
      setState({ busy: false, error, message: '' });
      return false;
    } finally {
      pending.current = false;
    }
  }

  return { ...state, run };
}
