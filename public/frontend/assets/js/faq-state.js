for (const question of document.querySelectorAll(".faq-list details")) {
  const row = question.querySelector("summary");
  const syncExpanded = () => row.setAttribute("aria-expanded", String(question.open));
  syncExpanded();
  question.addEventListener("toggle", syncExpanded);
}
