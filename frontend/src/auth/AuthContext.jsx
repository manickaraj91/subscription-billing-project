import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from "react";
import { api, session } from "../api/client.js";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(session.getUser);

    const clear = useCallback(() => {
        session.clear();
        setUser(null);
    }, []);

    // Any expired token anywhere in the app signs the user out.
    useEffect(() => {
        window.addEventListener("auth:expired", clear);
        return () => window.removeEventListener("auth:expired", clear);
    }, [clear]);

    const saveSession = useCallback((token, u) => {
        session.save(token, u);
        setUser(u);
    }, []);

    const login = useCallback(
        async (path, email, password) => {
            const { data } = await api(path, {
                method: "POST",
                body: { email, password },
                auth: false,
            });
            saveSession(data.token, data.user);
            return data.user;
        },
        [saveSession],
    );

    const logout = useCallback(async () => {
        try {
            await api("/auth/logout", { method: "POST" });
        } catch {
            // Already signed out on the server. Clear locally anyway.
        }
        clear();
    }, [clear]);

    const value = useMemo(
        () => ({ user, login, logout, saveSession }),
        [user, login, logout, saveSession],
    );

    return (
        <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
    );
}

export function useAuth() {
    return useContext(AuthContext);
}
