const BASE = "/api/v1";

// Separate storage per role, so a merchant and a customer can be signed in at once in the same browser.
const keyFor = (role) => (role === "customer" ? "sb_customer" : "sb_merchant");

// The role for this tab is read from the URL, so each tab keeps its own session.
const roleFromPath = () =>
    window.location.pathname.startsWith("/customer") ? "customer" : "merchant";

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
        this.body = null;
    }
}

export const session = {
    getToken: (role = roleFromPath()) =>
        sessionStorage.getItem(`${keyFor(role)}_token`),
    getUser: (role = roleFromPath()) =>
        JSON.parse(sessionStorage.getItem(`${keyFor(role)}_user`) || "null"),
    save(token, user) {
        const role = user.role === "customer" ? "customer" : "merchant";
        sessionStorage.setItem(`${keyFor(role)}_token`, token);
        sessionStorage.setItem(`${keyFor(role)}_user`, JSON.stringify(user));
    },
    clear(role = roleFromPath()) {
        sessionStorage.removeItem(`${keyFor(role)}_token`);
        sessionStorage.removeItem(`${keyFor(role)}_user`);
    },
};

export async function api(
    path,
    { method = "GET", body, auth = true, headers: extra = {} } = {},
) {
    const headers = { Accept: "application/json", ...extra };
    if (body !== undefined) headers["Content-Type"] = "application/json";

    const token = session.getToken();
    if (auth && token) headers.Authorization = `Bearer ${token}`;

    const res = await fetch(BASE + path, {
        method,
        headers,
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (res.status === 204) return null;

    const json = await res.json().catch(() => ({}));

    if (!res.ok) {
        if (res.status === 401 && auth)
            window.dispatchEvent(new Event("auth:expired"));

        const err = new ApiError(
            json.message || `Request failed (${res.status})`,
            res.status,
            json.errors || {},
        );
        err.body = json;
        throw err;
    }

    return json;
}

export function errorText(err) {
    const details = err?.errors
        ? Object.values(err.errors).flat().join(" ")
        : "";
    return details
        ? `${err.message} ${details}`
        : err?.message || "Something went wrong.";
}
