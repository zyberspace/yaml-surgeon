# Security Policy

## Supported Versions

YAML Surgeon is still in alpha, so only the latest release gets security fixes.

## Reporting a Vulnerability

If you think you found a vulnerability in YAML Surgeon, report it through GitHub's
[private reporting form](https://github.com/zyberspace/yaml-surgeon/security/advisories/new).

Don't report a vulnerability in a **public** issue, discussion or pull request, because attackers can read it there
before a fix exists.

Include as many of these details as you can, because each one helps me understand and fix the vulnerability:

- The YAML that triggers it;
- The PHP code that parses, changes or writes the YAML;
- The version or commit of YAML Surgeon;
- What an attacker can do with it.

If you used an AI tool to find the vulnerability, to reproduce it or to write your report, say so and explain how you
used the tool. Using an AI tool doesn't disqualify your report, but it changes how I check the report.

## How I Handle Reports

I reply to every report as soon as I can. I don't run a bug bounty program, so I don't pay for reports.

A confirmed vulnerability goes before all my other work, and I release the fix as soon as it's ready.

After the release, I publish a security advisory on GitHub with a CVE ID. `composer audit` and Dependabot use these
advisories to warn everyone who uses an affected version. The advisory credits you, unless you ask me not to.

## Scope

I treat a bug as a vulnerability when an attacker can use it to leak data, change data or stop an application that
uses YAML Surgeon as the docs describe.

### In Scope

- A small YAML file makes YAML Surgeon hang, or use far more memory or time than the size of the file explains.
- A value that an attacker controls changes the structure of the file that YAML Surgeon writes, for example by adding
  a key or by ending the document.
- A tag makes YAML Surgeon create an object, load a class or run code.
- `Dumper::writeFile()` changes a file other than the one you passed to it, for example through its temporary file.
  When you pass a symbolic link, it changes the file that the link points to, and that is intended.

### Out of Scope

- What your application does with the values it reads. YAML Surgeon returns what the file says, so check a value
  before you use it, for example as a path or a URL.
- A large file that takes time and memory in proportion to its size.
- The development setup, meaning the Docker image, the CI workflow, the tests and their tools. Your application never
  runs them.
- A vulnerability in PHPUnit, PHPStan, Infection or another development tool. Report it to that project.
