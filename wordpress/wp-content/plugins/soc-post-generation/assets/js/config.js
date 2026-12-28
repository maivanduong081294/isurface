/** Trang cấu hình bài viết: thanh nhảy nhanh giữa các khung và số từ của từng prompt. */
(() => {
  const container = document.getElementById("postbox-container-2");
  const form = document.getElementById("post");
  if (!container || !form || !container.querySelector(".pg-cfg")) return;

  // Thanh nhảy nhanh: đúng những khung đang hiện, theo thứ tự trên trang.
  const nav = document.createElement("nav");
  nav.className = "pg-cfg-nav";
  nav.setAttribute("aria-label", "Các phần cấu hình");
  container.prepend(nav);
  let shown = "";
  let links = new Map();
  const visible = new Set();

  const mark = () => {
    const current = [...links.keys()].find((box) => visible.has(box));
    links.forEach((link, box) => {
      if (box === current) {
        if (!link.hasAttribute("aria-current")) nav.scrollTo({ left: link.offsetLeft - nav.offsetLeft - 60 });
        link.setAttribute("aria-current", "true");
      } else link.removeAttribute("aria-current");
    });
  };
  const watcher = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => (entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target)));
      mark();
    },
    { rootMargin: "-110px 0px -45% 0px" }
  );

  const build = () => {
    const boxes = [...container.querySelectorAll(".postbox")].filter((box) => getComputedStyle(box).display !== "none");
    const signature = boxes.map((box) => box.id).join();
    if (signature === shown) return;
    shown = signature;
    watcher.disconnect();
    visible.clear();
    links = new Map();
    nav.replaceChildren(
      ...boxes.map((box) => {
        const link = document.createElement("a");
        link.href = `#${box.id}`;
        link.textContent = box.querySelector(".postbox-header h2").textContent.trim();
        link.addEventListener("click", (event) => {
          event.preventDefault();
          if (box.classList.contains("closed")) box.querySelector(".handlediv")?.click();
          box.scrollIntoView({ behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
          box.querySelector(".postbox-header h2").setAttribute("tabindex", "-1");
          box.querySelector(".postbox-header h2").focus({ preventScroll: true });
        });
        links.set(box, link);
        watcher.observe(box);
        return link;
      })
    );
  };
  build();
  new MutationObserver(build).observe(container, { subtree: true, childList: true, attributes: true, attributeFilter: ["class", "style"] });

  // Số từ của prompt trong từng bước.
  const steps = [...document.querySelectorAll(".pg-cfg-step")];
  const count = (step) => {
    const text = [...step.querySelectorAll("textarea")].map((area) => area.value).join(" ").trim();
    const size = step.querySelector(".pg-cfg-size");
    size.textContent = text ? `${text.split(/\s+/).length.toLocaleString("vi-VN")} ${size.dataset.unit}` : size.dataset.empty;
    size.classList.toggle("is-empty", !text);
  };
  steps.forEach((step) => {
    count(step);
    step.addEventListener("input", () => count(step));
    step.addEventListener("change", () => count(step));
  });

  // Ô bắt buộc còn trống nằm trong phần đang thu gọn: mở ra trước khi admin.js cuộn tới.
  form.addEventListener(
    "submit",
    () => {
      form.querySelectorAll(".pg-cfg details:not([open])").forEach((item) => {
        if ([...item.querySelectorAll(".spg-meta-box-required")].some((field) => !String(field.value || "").trim())) item.open = true;
      });
    },
    true
  );
})();
