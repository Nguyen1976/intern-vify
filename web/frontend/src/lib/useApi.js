import { useCallback, useEffect, useState } from 'react';
import { api } from './api';

/** Hook GET đơn giản: { data, error, loading, reload } */
export function useApi(path, query) {
    const [state, setState] = useState({ data: null, error: null, loading: true });
    const key = JSON.stringify(query ?? {});

    const load = useCallback(async () => {
        setState((s) => ({ ...s, loading: true, error: null }));
        try {
            setState({ data: await api(path, { query }), error: null, loading: false });
        } catch (error) {
            setState({ data: null, error, loading: false });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [path, key]);

    useEffect(() => {
        load();
    }, [load]);

    return { ...state, reload: load };
}
