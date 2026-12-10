module.exports = {
  css: ["assets/css/style.css"],
  content: [
    "./**/*.php",
    "./**/*.html",
    "./assets/js/**/*.js",
    "!./vendor/**",
    "!./node_modules/**",
  ],
  safelist: {
    // Classes added by JavaScript or built in PHP that PurgeCSS can't see
    standard: [
      "active",
      "show",
      "open",
      "hidden",
      "disabled",
      "selected",
      "error",
      "success",
    ],
    // Prefixes for class names built dynamically, e.g. "status-<?= $status ?>"
    greedy: [/^status-/, /^badge-/, /^alert-/, /^is-/, /^has-/],
  },
};
