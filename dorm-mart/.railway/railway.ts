import { defineRailway, github, project, service, volume } from "railway/iac";

// Production settings for dormmart.me. Replaces railway.toml, which Railway stops reading on 2027-01-01.
// Merging to dev does not apply changes here. From dorm-mart/ run:
//   npm install --no-save railway && railway config plan && railway config apply
// Never apply a plan that detaches or deletes a volume.
//
// Named partial: this file manages only what it lists. MySQL is set up in the dashboard.
export const partial = "dorm-mart";

export default defineRailway(() => {
  // Every uploaded photo lives here. Removing it from this file detaches it from the site.
  const uploads = volume("dorm-mart-volume", { region: "us-west2", sizeMB: 5000 });

  const dormMart = service("dorm-mart", {
    source: github("SameerJain/Dorm-Mart", { branch: "dev", checkSuites: false, rootDirectory: "dorm-mart" }),
    // The Docker build ignores buildCommand. It is a dashboard leftover, kept so this file matches Railway.
    build: { buildCommand: "PUBLIC_URL=/ npm run build", buildEnvironment: "V3", builder: "DOCKERFILE", dockerfilePath: "Dockerfile" },
    preDeploy: "php api/database/migrate_schema.php",
    // Traffic switches to a new deployment only once Apache serves the app shell.
    healthcheck: "/",
    healthcheckTimeout: 120,
    replicas: { "us-west2": 1 },
    domains: ["dormmart.me", "www.dormmart.me"],
    volumeMounts: { "/data/uploads": uploads },
  });

  return project("dorm-mart", {
    variables: { managed: false },
    resources: [dormMart, uploads],
  });
});
