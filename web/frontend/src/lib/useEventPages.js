import { useEffect, useState } from 'react';
import { api } from './api';

/**
 * Tải một danh sách sự kiện có phân trang ({ data, meta }) cho các trang dòng thời gian.
 * Đổi path / query → về trang 1. Lỗi thì bỏ danh sách cũ để không hiện dữ liệu sai.
 *   const { list, error, loading, page, setPage, retry } = useEventPages('/order-events', { customer: 31 });
 */
export function useEventPages(path, query = {}, notFoundMessage = null) {
    const queryKey = JSON.stringify(query);
    const [page, setPage] = useState(1);
    const [state, setState] = useState({ list: null, error: null, loading: true });
    const [attempt, setAttempt] = useState(0);
    const [prevKey, setPrevKey] = useState(`${path}?${queryKey}`);

    // Đổi đơn / khách (vd bấm sang khách khác) → về trang 1
    if (prevKey !== `${path}?${queryKey}`) {
        setPrevKey(`${path}?${queryKey}`);
        setPage(1);
    }

    useEffect(() => {
        if (!path) {
            setState({ list: null, error: null, loading: false }); // path null = không tải (vd id không hợp lệ)
            return undefined;
        }
        let active = true;
        setState((s) => ({ ...s, loading: true, error: null }));
        api(path, { query: { ...JSON.parse(queryKey), page: page > 1 ? page : null } })
            .then((list) => active && setState({ list, error: null, loading: false }))
            .catch((e) => {
                if (!active) return;
                const error = e.status === 404 && notFoundMessage ? new Error(notFoundMessage) : e;
                setState({ list: null, error, loading: false });
            });
        return () => {
            active = false;
        };
    }, [path, queryKey, page, attempt, notFoundMessage]);

    return { ...state, page, setPage, retry: () => setAttempt((n) => n + 1) };
}
