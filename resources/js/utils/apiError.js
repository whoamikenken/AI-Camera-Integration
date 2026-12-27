const DEFAULT_SAFE_ERROR = 'This section is temporarily unavailable. Please try again shortly.';

const SENSITIVE_ERROR_PATTERN =
    /SQLSTATE|Undefined table|relation\s+"|Connection:\s*\w+|Host:\s*\S+|Port:\s*\d+|Database:\s*\S+|SQL:\s*(?:select|insert|update|delete|with)\b|PDOException|QueryException|Stack trace|#0\s+\//i;

export function isServerError(err) {
    const status = err?.response?.status;
    return typeof status === 'number' && status >= 500;
}

export function sanitizeApiError(err, fallback = DEFAULT_SAFE_ERROR) {
    if (isServerError(err)) {
        return fallback;
    }

    const rawMessage = err?.response?.data?.message;
    if (typeof rawMessage !== 'string' || !rawMessage.trim()) {
        return fallback;
    }

    if (SENSITIVE_ERROR_PATTERN.test(rawMessage)) {
        return fallback;
    }

    return rawMessage.trim();
}

export default sanitizeApiError;
