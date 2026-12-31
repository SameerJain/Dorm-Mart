import { useNavigate } from "react-router-dom";
import PreLoginBranding from "../../../components/PreLoginBranding";
import { ArrowRightIcon } from "../../../components/Icons";

export default function PasswordConfirmationPage({
  children,
  columnPadding,
  centerButton = false,
}) {
  const navigate = useNavigate();
  const button = (
    <button
      onClick={() => navigate("/login")}
      className="w-full min-h-[44px] bg-sky-500 hover:bg-sky-600 text-white py-3 sm:py-3.5 rounded-lg flex items-center justify-center space-x-2 transition-all duration-200 hover:scale-105 hover:shadow-lg font-medium text-base sm:text-lg active:scale-95"
    >
      <span>Go to Login</span>
      <ArrowRightIcon className="w-5 h-5" />
    </button>
  );

  return (
    <div className="min-h-dvh lg:h-dvh flex flex-col lg:flex-row pre-login-bg lg:overflow-hidden">
      <PreLoginBranding />
      <div
        className={`w-full lg:w-1/2 flex flex-col items-center justify-center [justify-content:safe_center] ${columnPadding} pb-[max(1rem,env(safe-area-inset-bottom))] min-h-dvh lg:h-dvh pre-login-bg relative lg:overflow-y-auto lg:overscroll-contain`}
      >
        <div className="lg:hidden mb-6 sm:mb-8 text-center relative z-10">
          <h1 className="text-5xl sm:text-6xl font-serif text-gray-800 mb-3 leading-tight">
            Dorm Mart
          </h1>
          <h2 className="text-xl sm:text-2xl font-light text-gray-600 opacity-90 leading-relaxed">
            Wastage, who?
          </h2>
        </div>
        <div className="w-full max-w-md relative z-10">
          <div className="p-4 sm:p-6 md:p-8 rounded-lg relative bg-blue-600">
            <div
              className="absolute inset-0 rounded-lg bg-blue-600"
              style={{
                clipPath:
                  "polygon(0 0, 100% 0, 100% 85%, 95% 90%, 100% 95%, 100% 100%, 0 100%)",
              }}
            />
            <div className="relative z-10">
              <div className="text-center mb-6 sm:mb-8 md:mb-10">
                <div className="w-3 h-3 sm:w-3.5 sm:h-3.5 bg-black rounded-full mx-auto mb-4 sm:mb-5" />
                <h2 className="text-3xl sm:text-4xl md:text-5xl font-serif text-white leading-tight">
                  Check Your Email
                </h2>
              </div>
              {children}
              {centerButton ? (
                <div className="flex items-center justify-center">{button}</div>
              ) : (
                button
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
