import { useCallback } from "react";
import { useNavigate } from "react-router-dom";
import { useIdleTimer } from "../hooks/useIdleTimer";
import { logout } from "../utils/handleAuth";
import IdleTimeoutModal from "./IdleTimeoutModal";

/** Mounted once inside the authenticated layout: warns, then signs out. */
export default function IdleTimeoutWatcher() {
  const navigate = useNavigate();

  const handleTimeout = useCallback(async () => {
    await logout();
    navigate("/login", { replace: true });
  }, [navigate]);

  const { showWarning, secondsLeft, staySignedIn } = useIdleTimer({
    onTimeout: handleTimeout,
  });

  return (
    <IdleTimeoutModal
      showWarning={showWarning}
      secondsLeft={secondsLeft}
      onStay={staySignedIn}
    />
  );
}
