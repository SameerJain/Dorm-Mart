import { useRef } from "react";
import { useModalFocus } from "../../../hooks/useModalFocus";

export default function ImageCropperModal({
  cropCanvasRef,
  cropContainerRef,
  cropImageSrc,
  handleCropCancel,
  handleCropConfirm,
  cropAxis,
  moveSelection,
  onCropMouseMove,
  onCropMouseUp,
  previewBoxSize,
  selection,
  showCropper,
  startDrag,
}) {
  const panelRef = useRef(null);
  useModalFocus(panelRef, { active: showCropper, onClose: handleCropCancel });

  if (!showCropper) return null;

  return (
    <div className="fixed inset-0 z-[999] flex items-center justify-center bg-black/60 p-4">
      <div ref={panelRef} role="dialog" aria-modal="true" aria-labelledby="crop-image-title" className="max-h-[90dvh] w-full max-w-3xl overflow-y-auto rounded-lg bg-white p-3 shadow-2xl dark:bg-gray-950 md:p-5">
        <h2 id="crop-image-title" className="text-lg font-semibold text-gray-900 dark:text-gray-50 mb-2">
          Crop Image
        </h2>
        <p className="text-sm text-gray-500 dark:text-gray-400 mb-4">
          Drag the square or use the slider to position the crop.
        </p>

        <div className="flex justify-center">
          <div
            ref={cropContainerRef}
            role="presentation"
            onMouseMove={onCropMouseMove}
            onMouseUp={onCropMouseUp}
            onMouseLeave={onCropMouseUp}
            onTouchMove={onCropMouseMove}
            onTouchEnd={onCropMouseUp}
            className="relative bg-gray-100 dark:bg-gray-900 overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700 select-none"
            style={{
              width: `${previewBoxSize}px`,
              height: `${previewBoxSize}px`,
              touchAction: "none",
            }}
          >
            {cropImageSrc ? (
              <>
                <img
                  src={cropImageSrc}
                  alt="to crop"
                  draggable={false}
                  className="w-full h-full object-contain pointer-events-none"
                />

                <div
                  role="presentation"
                  onMouseDown={startDrag}
                  onTouchStart={startDrag}
                  style={{
                    position: "absolute",
                    left: `${selection.x}px`,
                    top: `${selection.y}px`,
                    width: `${selection.size}px`,
                    height: `${selection.size}px`,
                    border: "2px dashed #3b82f6",
                    borderRadius: "8px",
                    boxShadow: "0 0 0 9999px rgba(0,0,0,0.25)",
                    cursor: "move",
                    pointerEvents: "auto",
                    touchAction: "none",
                  }}
                />
              </>
            ) : (
              <div className="w-full h-full flex items-center justify-center text-gray-400">
                Loading...
              </div>
            )}
          </div>
        </div>

        {cropImageSrc && (
          <label className="mt-3 block text-sm text-gray-900 dark:text-gray-100">
            {cropAxis === "x" ? "Horizontal" : "Vertical"} crop position
            <input
              type="range"
              min={0}
              max={Math.ceil(previewBoxSize - selection.size)}
              value={Math.round(selection[cropAxis])}
              onChange={({ target }) => cropAxis === "x"
                ? moveSelection(target.valueAsNumber, selection.y)
                : moveSelection(selection.x, target.valueAsNumber)}
              className="block w-full h-8 accent-blue-600"
            />
          </label>
        )}

        <canvas
          ref={cropCanvasRef}
          width={360}
          height={360}
          className="hidden"
        />

        <div className="mt-5 flex flex-wrap justify-end gap-3">
          <button
            type="button"
            onClick={handleCropCancel}
            className="px-4 py-2 coarse:min-h-[44px] rounded-lg border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-900/40"
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={handleCropConfirm}
            className="px-4 py-2 coarse:min-h-[44px] rounded-lg bg-blue-600 text-white font-medium hover:bg-blue-700"
          >
            Crop &amp; Use
          </button>
        </div>
      </div>
    </div>
  );
}
