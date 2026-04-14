# UserInterfaceHook Plugin - CompromisedPasswordChecker

## Requirements
                                                                                                        
| Component | Version(s)                     | Link                      |
|-----------|--------------------------------|---------------------------|
| PHP       | ![](https://img.shields.io/badge/8.2-blue.svg) ![](https://img.shields.io/badge/8.3-blue.svg)   | [PHP](https://php.net)    |
| ILIAS     | ![](https://img.shields.io/badge/10-orange.svg) to ![](https://img.shields.io/badge/10.999-orange.svg) | [ILIAS](https://ilias.de) |

---

## Table of contents

<!-- TOC -->
* [UserInterfaceHook Plugin - CompromisedPasswordChecker](#userinterfacehook-plugin---compromisedpasswordchecker)
  * [Requirements](#requirements)
  * [Table of contents](#table-of-contents)
  * [Installation](#installation)
  * [Usage](#usage)
<!-- TOC -->

---

## Installation


1. Clone this repository to **public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/CompromisedPasswordChecker**
2. Install the Composer dependencies
   ```bash
   cd public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/CompromisedPasswordChecker
   composer install --no-dev
   ```
   Developers **MUST** omit the `--no-dev` argument.
3. Login to ILIAS with an administrator account (e.g. root)
4. Select **Plugins** in **Extending ILIAS** inside the **Administration** main menu.
5. Search for the **CompromisedPasswordChecker** plugin in the list of plugin and choose **Install** from the **Actions** drop-down.
6. Choose **Activate** from the **Actions** dropdown.

### Patch

This plugin requires a patch to work properly.

To apply the patch go to the ilias installation path (where **ilias.php**) is located.   
Open a terminal and execute the ``git apply`` command.

```bash
cd /var/www/<ilias installation path>
git apply public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/CompromisedPasswordChecker/patch/check_password_compromised.patch
```

## Usage

***ToDo***
