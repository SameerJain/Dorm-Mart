import { fixupPluginRules } from "@eslint/compat";
import restrictedGlobals from "confusing-browser-globals";
import importPlugin from "eslint-plugin-import";
import jsxA11y from "eslint-plugin-jsx-a11y";
import react from "eslint-plugin-react";
import reactHooks from "eslint-plugin-react-hooks";
import globals from "globals";

// The rules eslint-config-react-app had. That package is abandoned and stops at ESLint 8.
const warn = (...names) => Object.fromEntries(names.map((name) => [name, "warn"]));
const webpackImport = "Please use import() instead.";

const appRules = {
  ...warn(
    "array-callback-return", "getter-return", "no-array-constructor", "no-caller", "no-const-assign",
    "no-control-regex", "no-delete-var", "no-dupe-args", "no-dupe-class-members", "no-dupe-keys",
    "no-duplicate-case", "no-empty-character-class", "no-empty-pattern", "no-eval", "no-ex-assign",
    "no-extend-native", "no-extra-bind", "no-extra-label", "no-fallthrough", "no-func-assign",
    "no-global-assign", "no-implied-eval", "no-invalid-regexp", "no-iterator", "no-label-var",
    "no-lone-blocks", "no-loop-func", "no-multi-str", "no-new-func", "no-new-native-nonconstructor",
    "no-new-wrappers", "no-obj-calls", "no-object-constructor", "no-octal", "no-octal-escape",
    "no-redeclare", "no-regex-spaces", "no-script-url", "no-self-assign", "no-self-compare",
    "no-sequences", "no-shadow-restricted-names", "no-sparse-arrays", "no-template-curly-in-string",
    "no-this-before-super", "no-throw-literal", "no-unreachable", "no-unsafe-negation",
    "no-unused-labels", "no-useless-computed-key", "no-useless-concat",
    "no-useless-constructor", "no-useless-escape", "no-useless-rename", "no-with", "require-yield",
    "use-isnan", "valid-typeof",
    "import/no-anonymous-default-export",
    "react/jsx-no-comment-textnodes", "react/jsx-no-duplicate-props", "react/jsx-no-target-blank",
    "react/no-danger-with-children", "react/no-direct-mutation-state", "react/no-is-mounted",
    "react/style-prop-object", "react-hooks/exhaustive-deps",
    "jsx-a11y/alt-text", "jsx-a11y/anchor-has-content", "jsx-a11y/anchor-is-valid",
    "jsx-a11y/aria-activedescendant-has-tabindex", "jsx-a11y/aria-props", "jsx-a11y/aria-proptypes",
    "jsx-a11y/aria-unsupported-elements", "jsx-a11y/heading-has-content", "jsx-a11y/iframe-has-title",
    "jsx-a11y/img-redundant-alt", "jsx-a11y/no-access-key", "jsx-a11y/no-distracting-elements",
    "jsx-a11y/no-redundant-roles", "jsx-a11y/role-has-required-aria-props",
    "jsx-a11y/role-supports-aria-props", "jsx-a11y/scope",
  ),
  "default-case": ["warn", { commentPattern: "^no default$" }],
  eqeqeq: ["warn", "smart"],
  "no-cond-assign": ["warn", "except-parens"],
  "no-labels": ["warn", { allowLoop: true, allowSwitch: false }],
  "no-restricted-syntax": ["warn", "WithStatement"],
  "no-use-before-define": ["warn", { functions: false, classes: false, variables: false }],
  "no-unused-vars": ["warn", { args: "none", caughtErrors: "none", ignoreRestSiblings: true }],
  strict: ["warn", "never"],
  "unicode-bom": ["warn", "never"],
  "jsx-a11y/aria-role": ["warn", { ignoreNonDOM: true }],
  "react/forbid-foreign-prop-types": ["warn", { allowInPropTypes: true }],
  "react/jsx-pascal-case": ["warn", { allowAllCaps: true, ignore: [] }],
  "no-undef": "error",
  "no-restricted-globals": ["error", ...restrictedGlobals],
  "no-restricted-properties": [
    "error",
    { object: "require", property: "ensure", message: webpackImport },
    { object: "System", property: "import", message: webpackImport },
  ],
  "no-unused-expressions": ["error", { allowShortCircuit: true, allowTernary: true, allowTaggedTemplates: true }],
  "import/first": "error",
  "import/no-amd": "error",
  "import/no-webpack-loader-syntax": "error",
  "react/jsx-no-undef": "error",
  "react/jsx-uses-react": "warn",
  "react/jsx-uses-vars": "warn",
  "react/no-typos": "error",
  "react/require-render-return": "error",
  "react-hooks/rules-of-hooks": "error",
};

// Used only by `npm run lint:a11y`.
const a11yRules = {
  ...jsxA11y.flatConfigs.recommended.rules,
  "jsx-a11y/label-has-associated-control": ["error", { depth: 3 }],
  "jsx-a11y/media-has-caption": "off",
  "jsx-a11y/no-autofocus": "off",
};

export default [
  { ignores: ["src/__tests__/**"] },
  {
    files: ["src/**/*.{js,jsx}"],
    languageOptions: {
      parserOptions: { ecmaFeatures: { jsx: true } },
      globals: { ...globals.browser, ...globals.node, ...globals.es2021 },
    },
    plugins: {
      import: fixupPluginRules(importPlugin),
      "jsx-a11y": fixupPluginRules(jsxA11y),
      react: fixupPluginRules(react),
      "react-hooks": reactHooks,
    },
    settings: { react: { version: "19.3" } },
    rules: { ...appRules, ...(process.env.LINT_A11Y ? a11yRules : {}) },
  },
];
