import { portalEn } from "./portal-en";

const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

export const en = {
  meta: {
    siteTitle: "Careers at First Resources",
    titleTemplate: "%s · First Resources Careers",
    siteName: "First Resources Careers",
    siteDescription:
      "Jobs at First Resources, a leading palm oil producer with plantations, mills and processing plants in Riau, East Kalimantan and West Kalimantan.",
  },
  common: {
    optional: "optional",
    language: "Language",
    yes: "Yes",
    no: "No",
    choose: "Select",
    remove: "Remove",
    typeToSearch: "Type to search…",
    noMatch: "No match",
    moreMatches: (n: number) => `${n} more, type to narrow the list`,
    cancel: "Cancel",
    send: "Send",
    showPassword: "Show password",
    hidePassword: "Hide password",
  },
  brand: { careers: "Careers", homeAria: "First Resources, careers home" },
  nav: {
    jobs: "Jobs",
    login: "Log in",
    portal: "Candidate portal",
    logout: "Log out",
  },
  footer: {
    scamNotice:
      "First Resources never charges any fee during recruitment. Beware of scams using the company name. Official information is only sent from company email addresses.",
    candidates: "Candidates",
    allJobs: "All jobs",
    info: "Information",
    privacy: "Privacy policy",
  },

  home: {
    eyebrow: "Careers · First Resources",
    title: "Build your career with First Resources.",
    lead: "Find open roles across our estates, palm oil mills and offices. Apply directly, no account needed.",
    searchLabel: "Search jobs",
    searchPlaceholder: "Role, department or location",
    search: "Search",
    newlyOpened: "Just opened",
    allJobs: "All jobs",
    aboutEyebrow: "01. About us",
    // Sumber: first-resources.com — Corporate Profile & Vision, Mission & Values (diparafrasekan).
    aboutTitle:
      "One of the region's leading palm oil producers, managing over 200,000 hectares of oil palm plantations in Indonesia.",
    facts: [
      { k: "Since 1992", v: "Established in 1992 and listed on the Singapore Exchange since 2007" },
      { k: "Operations", v: "Oil palm plantations across Riau, East Kalimantan and West Kalimantan" },
      {
        k: "Business",
        v: "From growing oil palms and milling CPO and palm kernel to refining, fractionation, biodiesel and kernel crushing, sold to local and international markets",
      },
    ],
    sustainability:
      "We are committed to producing sustainable palm oil: maximising output while minimising the environmental and social impact of our operations.",
    visionLabel: "Vision",
    vision: "To be a leading oil palm-focused agribusiness, known for excellence.",
    missionLabel: "Mission",
    mission: [
      "Keep growing shareholder value through growth and profitability",
      "Be an employer of choice, with a high-performing team driven towards business excellence",
      "Be an efficient producer with the highest productivity and the lowest production cost",
      "Be an environmentally and socially responsible corporate citizen",
    ],
    valuesLabel: "Our values",
    values: ["Loyalty", "Integrity", "Diligence", "Persistence", "Care"],
    jobsEyebrow: "02. Jobs",
    openNow: "Open now",
    noOpenJobs: "No vacancies are open right now. Please check back later.",
    seeAll: (n: number) => `See all (${n})`,
  },

  employment: { FULL_TIME: "Permanent", CONTRACT: "Contract", INTERNSHIP: "Internship", TRAINEE: "Trainee" },

  jobs: {
    metaTitle: "Jobs",
    metaDescription: "Open jobs at First Resources: estates, mills and offices.",
    eyebrow: "Jobs",
    countMatching: (n: number) => plural(n, "matching job", "matching jobs"),
    countOpen: (n: number) => plural(n, "open position", "open positions"),
    emptyTitle: "No matching jobs yet.",
    emptyBody: "Try another keyword or clear the filters. New roles open whenever a manpower request is approved.",
    seeAll: "See all jobs",
    postedAgo: (rel: string) => `Posted ${rel}`,
    closesIn: (d: number) => (d === 0 ? "Closes today" : `Closes in ${plural(d, "day", "days")}`),
    closed: "Closed",
    filters: {
      keyword: "Keyword",
      keywordPlaceholder: "Search role or keyword",
      department: "Department",
      allDepartments: "All departments",
      location: "Location",
      allLocations: "All locations",
      type: "Type",
      allTypes: "All types",
      search: "Search",
      reset: "Reset",
    },
  },

  job: {
    backToAll: "All jobs",
    openings: (n: number) => plural(n, "opening", "openings"),
    applyBy: (date: string) => `Apply by ${date}`,
    closedNotice: (date: string) => `This job closed on ${date}. See other open roles below.`,
    whatYoullDo: "What you'll do",
    whatWeLookFor: "What we're looking for",
    whatYouGet: "What you'll get",
    niceToHave: "Nice to have",
    qualEducation: (level: string | null, major: string | null) =>
      level ? `Minimum education ${level}${major ? `, majoring in ${major}` : ""}` : `Major: ${major}`,
    qualExperience: (years: number) =>
      years === 0 ? "Fresh graduates are welcome" : `At least ${plural(years, "year", "years")} of work experience`,
    qualLanguage: (language: string, written: string | null, spoken: string | null) => {
      const levels = [written && `written: ${written}`, spoken && `spoken: ${spoken}`].filter(Boolean).join(", ");
      return levels ? `${language} (${levels})` : language;
    },
    duration: (months: number) => plural(months, "month", "months"),
    applyCta: "Apply for this role",
    applyHint: "No account needed. Fill in a short profile and upload your CV. If you move forward, we email you a login to the candidate portal.",
    closedApply: "Applications for this role are closed.",
    share: "Share",
    linkCopied: "Link copied",
    sendVia: "Send via",
    copy: "Copy",
    shareTitle: (title: string) => `${title} at First Resources`,
    ptkNo: "Request no.",
    company: "Company",
    posted: "Posted",
    manager: "Reports to",
    region: "Region",
    stillOpen: "Still open",
    closesShort: (date: string) => `Closes ${date}`,
  },

  apply: {
    metaTitle: "Submit application",
    back: "Back to job",
    applyingFor: "Application for",
    closed: "This job is closed.",
    intro: "No account needed. Fill in the details below. They go straight to our recruitment team.",
    sections: { contact: "Contact details", background: "Background", cv: "CV" },
    fields: {
      email: "Email",
      phone: "Mobile / WhatsApp",
      firstName: "First name",
      lastName: "Last name",
      birthDate: "Date of birth",
      domicile: "Province of residence",
      sourceInfo: "How did you hear about this job?",
      freshGraduate: "I'm a fresh graduate",
      freshGraduateHint: "No full-time work experience yet.",
      lastEducation: "Last education",
      yearsOfExperience: "Years of experience",
      positionExperience: "Last position",
      positionHint: "Search your last position, e.g. Field Assistant. Not in the list? Choose “Use …” to keep what you typed.",
      lastCompany: "Last company",
      lastCompanyHint: "The company of the position above, e.g. PT. Sawit Makmur.",
      cv: "Curriculum vitae",
    },
    emailHint: "We use this email for every update and for your portal login if you move forward.",
    consentPre: "I agree that First Resources may process my personal data for recruitment purposes in accordance with the",
    consentLink: "Privacy Policy",
    consentPost: "and Law No. 27/2022 on Personal Data Protection. I can request deletion of my data at any time.",
    submit: "Submit application",
    submitting: "Submitting…",
    sent: {
      metaTitle: "Application sent",
      eyebrow: "Application sent",
      title: "Thank you. Your application is with our recruitment team.",
      next: "What happens next",
      steps: [
        "The recruitment team and the hiring manager review your profile and CV.",
        "If you're selected, we email you a login to the candidate portal.",
        "In the portal you complete the full application form and follow every next step.",
      ],
      note: "Not selected for this role? Your profile stays on file for other openings.",
      backToJobs: "See other jobs",
    },
  },


  validation: {
    phone: "Use an Indonesian mobile number, e.g. 0812xxxxxxx",
    level: "Select a level",
    firstName: "Enter your first name",
    positionExperience: "Pick your last position from the list, or keep what you typed",
    lastCompany: "Enter your last company",
    maxChars: (n: number) => `Max. ${n} characters`,
    birthDate: "Enter your date of birth",
    age: "Age must be between 17 and 65",
    domicile: "Choose your province of residence",
    sourceInfo: "Tell us how you heard about this job",
    numbersOnly: "Numbers only",
    yearsTooMany: "Years of experience does not fit your age",
    cvRequired: "Upload your CV as a PDF",
    email: "Invalid email",
    passwordMin: "At least 8 characters",
    passwordLetter: "Must contain a letter",
    passwordNumber: "Must contain a number",
    passwordMatch: "Passwords don't match",
    consent: "You must agree to the processing of your data",
  },

  errors: {
    jobClosed: "This job is closed.",
    alreadyApplied: "We already have an application for this role from this email. We'll contact you about it.",
    invalidCredentials: "Incorrect email or password.",
    notActivated: "This account isn't active yet. Open the activation link in your portal invitation email.",
    credentialsRequired: "Email and password are required.",
    linkInvalid: "This link is no longer valid. Request a new one.",
    wrongPassword: "Your current password is incorrect.",
    stageLocked: "This step can't be changed any more. Refresh the page to see the latest status.",
    invalidData: "Invalid data.",
    sourceInfoChanged: "The options have changed. Please choose again.",
    incomplete: "Some information is still missing.",
    fileRequired: "Choose a file first.",
    reasonRequired: "Tell us the reason (at least 3 characters).",
  },

  upload: {
    choose: "Choose file",
    replace: "Click to replace",
    hint: { pdf: "PDF, max. 2 MB.", document: "PDF, JPG or PNG, max. 5 MB.", zip: "ZIP, max. 20 MB." },
    invalid: { pdf: "Use a PDF file up to 2 MB.", document: "Use a PDF, JPG or PNG file up to 5 MB.", zip: "Use a ZIP file up to 20 MB." },
  },

  portal: portalEn,

  privacy: {
    metaTitle: "Privacy policy",
    eyebrow: "Information",
    title: "First Resources Candidate Privacy Policy",
    back: "Back",
    sections: [
      ["Data we collect", "When you apply: contact details, date of birth, education, experience and CV. In the candidate portal: the full application and compensation form and, later in the process, employment documents such as ID card, tax number and bank details."],
      ["Purpose", "Data is used only for First Resources' recruitment and, if you are hired, for employment administration in the HRIS."],
      ["Storage & security", "Data is stored on company servers with access limited to the recruitment and HR teams. Identity documents are kept in private storage and can only be opened by authorised staff."],
      ["Retention", "Data of candidates who are not hired is kept for up to 2 years for other openings, unless you request earlier deletion."],
      ["Your rights", "Under Law No. 27 of 2022 on Personal Data Protection, you have the right to access, correct and request deletion of your data and to withdraw consent at any time."],
    ] as [string, string][],
  },

  portalNotFound: {
    title: "Application not found.",
    body: "This application isn't in your portal. It may belong to another account or hasn't been opened by the recruitment team yet.",
    cta: "Back to my applications",
  },

  notFound: {
    metaTitle: "Page not found",
    title: "Page not found.",
    body: "The job may have moved or the link has a typo.",
    cta: "See open jobs",
  },

  error: {
    title: "Something went wrong.",
    body: "We couldn't load this page. Please try again in a moment.",
    retry: "Try again",
    code: (digest: string) => `Error code: ${digest}`,
  },

  loading: "Loading…",
};

export type Dict = typeof en;
