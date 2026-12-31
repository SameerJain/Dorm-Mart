import { useNavigate } from "react-router-dom";
import PreLoginBranding from "../components/PreLoginBranding";

function WelcomePage() {
  const navigate = useNavigate();
  const features = [
    { icon: "🛍️", title: "Buy & Sell", description: "Trade with students" },
    { icon: "💰", title: "Spend less", description: "Great campus deals" },
    { icon: "🌱", title: "Go Green", description: "Reduce, reuse" },
    { icon: "🤝", title: "Trusted", description: "Secure platform" },
  ];

  return (
    <div className="min-h-dvh lg:h-dvh flex flex-col lg:flex-row pre-login-bg lg:overflow-hidden">
      <PreLoginBranding animate={true} animateText={true} />

      <div className="w-full lg:w-1/2 flex flex-col items-center justify-center [justify-content:safe_center] p-4 pt-[max(1rem,env(safe-area-inset-top))] sm:p-6 md:p-8 md:pt-16 md:pb-8 lg:py-8 pb-[max(1rem,env(safe-area-inset-bottom))] min-h-dvh lg:h-dvh pre-login-bg relative lg:overflow-y-auto lg:overscroll-contain">
        <div className="lg:hidden mb-6 sm:mb-8 md:mb-10 text-center relative z-10">
          <h1 className="text-5xl sm:text-6xl md:text-8xl font-serif text-gray-800 mb-3 leading-tight">
            Dorm Mart
          </h1>
          <h2 className="text-xl sm:text-2xl md:text-4xl font-light text-gray-600 opacity-90 leading-relaxed">
            Wastage, who?
          </h2>
        </div>

        <p className="w-full max-w-md md:max-w-xl mb-4 text-center text-sm sm:text-base text-gray-700 relative z-10">
          A student marketplace built as a UB CSE 442 Software Engineering course project. Independent student work, not affiliated with, sponsored by, or endorsed by the University at Buffalo.
        </p>

        <div className="w-full max-w-md md:max-w-xl relative z-10">
          <div className="p-4 sm:p-6 md:p-10 rounded-lg relative bg-blue-600">
            <div
              className="absolute inset-0 rounded-lg bg-blue-600"
              style={{
                clipPath:
                  "polygon(0 0, 100% 0, 100% 85%, 95% 90%, 100% 95%, 100% 100%, 0 100%)",
              }}
            ></div>

            <div className="relative z-10">
              <div className="text-center mb-6 sm:mb-8 md:mb-10">
                <div className="w-3 h-3 sm:w-3.5 sm:h-3.5 md:w-4 md:h-4 bg-black rounded-full mx-auto mb-4 sm:mb-5"></div>
                <h2 className="text-3xl sm:text-4xl md:text-5xl font-serif text-white leading-tight">
                  Welcome!
                </h2>
              </div>

              <div className="grid grid-cols-2 gap-3 sm:gap-4 md:gap-5 mb-6 sm:mb-8 md:mb-10">
                {features.map((feature, index) => (
                  <div
                    key={index}
                    className="bg-white/5 rounded-lg p-3 sm:p-4 md:p-5"
                  >
                    <div className="text-2xl sm:text-3xl md:text-4xl mb-1 sm:mb-1.5 md:mb-2">
                      {feature.icon}
                    </div>
                    <h3 className="text-xs sm:text-sm md:text-base font-semibold text-white mb-1 leading-tight">
                      {feature.title}
                    </h3>
                    <p className="text-xs sm:text-sm md:text-base text-white leading-relaxed">
                      {feature.description}
                    </p>
                  </div>
                ))}
              </div>

              <div className="flex flex-col sm:flex-row gap-4 md:gap-5">
                <button
                  onClick={() => navigate("/login")}
                  className="flex-1 min-h-[44px] px-5 py-3 sm:py-3.5 md:py-5 bg-sky-500 hover:bg-sky-600 rounded-lg text-white font-semibold text-base sm:text-lg md:text-xl transition-all duration-200 shadow-md hover:shadow-lg focus:outline-none focus:ring-4 focus:ring-sky-400/30 active:scale-95"
                >
                  Log In
                </button>

                <button
                  onClick={() => navigate("/create-account")}
                  className="flex-1 min-h-[44px] px-5 py-3 sm:py-3.5 md:py-5 bg-teal-400 hover:bg-teal-500 rounded-lg text-white font-semibold text-base sm:text-lg md:text-xl transition-all duration-200 shadow-md hover:shadow-lg focus:outline-none focus:ring-4 focus:ring-teal-300/30 active:scale-95"
                >
                  Create Account
                </button>
              </div>
            </div>
          </div>
        </div>

        <nav aria-label="About Dorm Mart" className="mt-4 flex flex-wrap justify-center gap-x-4 gap-y-1 text-sm text-gray-700 relative z-10">
          <a href="about.html" className="underline hover:text-gray-900">About our CSE 442 Demo Day project</a>
          <a href="#/safety" className="underline hover:text-gray-900">Safety</a>
          <a href="#/privacy-policy" className="underline hover:text-gray-900">Privacy</a>
          <a href="#/terms-of-service" className="underline hover:text-gray-900">Terms</a>
          <a href="https://github.com/SameerJain/Dorm-Mart" className="underline hover:text-gray-900">UB CSE 442 project on GitHub</a>
        </nav>
      </div>
    </div>
  );
}

export default WelcomePage;
