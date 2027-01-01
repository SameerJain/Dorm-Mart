import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import ExploreSection from "./components/ExploreSection";
import ForYouSection from "./components/ForYouSection";
import HomeFeedTabs from "./components/HomeFeedTabs";
import HomeTopBar from "./components/HomeTopBar";
import { useHomeFeed } from "./hooks/useHomeFeed";

export default function LandingPage() {
  const navigate = useNavigate();
  const {
    activeTab,
    errorItems,
    exploreItems,
    forYouItems,
    hasPersonalization,
    interests,
    isLoading,
    quickFilterCategories,
    retry,
    selectTab,
  } = useHomeFeed();
  const [isMobile, setIsMobile] = useState(false);
  const [bannerIdx, setBannerIdx] = useState(0);

  const rotatingLines = isMobile
    ? ["Happy Shopping!"]
    : ["Welcome to Dorm Mart!", "Happy Shopping!"];
  const openExternalRoute = (url) => {
    window.location.href = url;
  };

  useEffect(() => {
    const checkMobile = () => setIsMobile(window.innerWidth < 768);
    checkMobile();
    window.addEventListener("resize", checkMobile);
    return () => window.removeEventListener("resize", checkMobile);
  }, []);

  useEffect(() => {
    const id = setInterval(
      () => setBannerIdx((previous) => (previous + 1) % rotatingLines.length),
      4000,
    );
    return () => clearInterval(id);
  }, [rotatingLines.length]);

  return (
    <div className="min-h-screen flex flex-col bg-gray-50 dark:bg-gray-900 overflow-x-hidden">
      <HomeTopBar
        bannerText={rotatingLines[bannerIdx]}
        interests={interests}
        navigate={navigate}
        openExternalRoute={openExternalRoute}
      />

      <HomeFeedTabs
        activeTab={activeTab}
        navigate={navigate}
        onSelectTab={selectTab}
        openExternalRoute={openExternalRoute}
        quickFilterCategories={quickFilterCategories}
      />

      <div className="w-full flex-1 px-1 sm:px-2 md:px-3 py-5 pb-10">
        <div className="grid grid-cols-1 gap-3 items-start">
          <div className="flex flex-col gap-6 min-w-0">
            {activeTab === "forYou" && (
              <ForYouSection
                hasPersonalization={hasPersonalization}
                items={forYouItems}
                showEmpty={!isLoading && !errorItems}
              />
            )}

            {activeTab === "explore" && (
              <ExploreSection items={exploreItems} showEmpty={!isLoading && !errorItems} />
            )}

            <div className="space-y-1">
              {isLoading && (
                <p className="text-center text-sm text-gray-500 dark:text-gray-400">
                  Loading your feed...
                </p>
              )}
              {errorItems && (
                <div className="text-center">
                  <p className="text-sm text-red-500">
                    Couldn't load listings right now.
                  </p>
                  <button
                    type="button"
                    onClick={retry}
                    className="mt-3 rounded-lg border border-gray-300 px-4 py-2 coarse:min-h-[44px] text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-gray-400 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                  >
                    Try again
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>

    </div>
  );
}
