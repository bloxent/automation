# Automation

When this happens, do that. Rules for your server, put together by choosing, without ever seeing a cron line.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The Automation page with five rules, each written as one sentence](art/page.webp)

## What you get

A page "Automation" on every server. A rule is read from top to bottom: **when** something happens, **only if** you like, **then** one step after the other.

- **When**: at a time (days, hours, an interval, with the next five times shown in your time zone), the server started, stopped or crashed, CPU,
  memory or disk usage is over a value for some minutes, a text appears in the console, nobody is online for some minutes, so many players are online,
  the server has been off for a while, it was installed or reinstalled, a backup finished or failed, the game or its software has an update, the server
  seems unused by its processor and network, or only by hand.
- **Only if**: up to eight conditions, of which all or at least one must hold: server on or off, players online, hours, days, CPU, memory or disk usage,
  running time, a backup young enough, how many backups there are, whether a file is there and how large it is, what the step before came to. And no more than so many times in so many minutes.
- **If … otherwise** and **Wait until**: two ways through one rule, and a step that waits until something holds, for as long as you allow.
- **Then**: send a command, tell the players, start, stop or restart with a countdown in the game, make a backup, delete old files after a look at which,
  write, copy, move and rename files, call a web address with a body and headers of your own, install the newest software of a Minecraft server, email
  the owner of the server, wait, or run another rule. Up to 50 steps, put in order by dragging or with the keyboard.
- **Try again**: a step that can safely be done twice is tried up to five more times when it fails.
- **Pause until** a date: the rule switches itself on again.
- **Copy to other servers**: one rule to up to 50 of your servers in one press. Each of them checks your rights and its limits anew.
- **Ready ones** to take with one press: restart every night with warnings, start again after a crash and tell you, at most three times an hour, backup and then restart,
  stop when nobody plays, clear old logs, a message every hour, an email when memory or disk is nearly full or a backup failed.
- **Test it** says whether the rule would run now and what each condition sees, then each step, without doing anything. **Run now** does it.
- **Leave out the next run** of a timed rule, and take it back if you like.
- **A history** of each rule: when, why, each step, how long it took, what the conditions saw, why a run was left out, and in plain words what went wrong.
- **Rules as a file**, to save or to take to another server. They come in switched off.
- **For the owner of the panel**: ready rules of your own that people take with one press or that come with every new server, and rules that stop servers
  nobody uses, with a warning first and the hours and the memory that saved.
- **Take over the schedules of the panel** as rules. The schedules stay as they are; the panel's own page works as before.

## Every feature in pictures

### Take a ready rule

A server with no rules offers ready ones. Use one as it is, or change it first.

![The ready rules, such as a nightly restart and a start after a crash](art/ready.webp)

The editor shows the rule as a list, above the choices it is made of.

![A ready rule opened in the editor](art/editor.webp)

### Make your own rule

Choose when it happens, only if you like, then the steps.

![A new rule with the choices for "When"](art/new.webp)

### Put the steps in order

Take a step by its handle and drag it where it belongs, also into "If" and out of it. With the keyboard the arrow keys do the same.

![A step that is being dragged to another place](art/order.webp)

### Files and web requests

Steps write, copy, move and rename files, and call an address with any body and headers of your own.

![A web request with headers and three more tries](art/web.webp)

### When the game has an update

Once for each new version: only a message, or steps such as a backup and the update itself.

![The choices for "The game has an update"](art/update.webp)

### Pause a rule, or copy it to your other servers

![The dialog that pauses a rule until a date](art/pause.webp)

![The dialog that copies a rule to other servers](art/spread.webp)

### Two ways through one rule

"If … otherwise" holds steps on both sides, and "Wait until" holds the rule back until something is true. The list above the choices shows it as it will run.

![A rule with conditions and two sides](art/branch.webp)

### Try it before it counts

"Test it" shows what would happen now, without doing it.

![The preview of what would happen now](art/trial.webp)

"Run now" does it, after a question.

![The question before a rule runs now](art/run.webp)

### See what happened

Each rule keeps a history: when, why, and how long it took.

![The history of a rule](art/history.webp)

### Ready rules from the owner of the panel

The owner writes them once, for all servers or only for some eggs and nodes, and sees how many use each.

![The ready rules in the admin area with the number of servers that use each](art/owner.webp)

A changed ready rule never changes anything by itself: it is an offer.

![The new version of a ready rule next to the one in use](art/offer.webp)

### Stop servers nobody uses

![The rules for unused servers and what they saved](art/idle.webp)

People see the warning above the console and can keep their server on.

![The warning above the console of a server](art/warning.webp)

### Set the limits for the panel

![The Automation settings in the admin area](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The Automation page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The Automation page on a phone">

In English, Arabic, German, French, Spanish, Russian and Chinese.

## With Zrzur Bot

Without Zrzur Bot nothing changes. With it, the step "Send a message" reaches a person through Zrzur or by email, as they chose under Notifications (a text over 500 characters goes by email). The maker of a rule hears privately when a run of it failed, at most once an hour for each rule, and when the rule switched itself off.

## With Plans

With the extension Plans you decide per group of eggs whether Automation is there at all, how many rules a server may have (the lower of the plan and the
setting counts), which actions a new rule may get and whether it may begin with a line of the console. Lowering takes nothing away: rules keep what they
have. While Automation is closed for a server its page is gone and its rules do not start. Without Plans nothing changes.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/automation/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/automation

The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

## Ready rules, and whose rights they use

Admin, Automation, "Ready rules". A ready rule **never acts with the rights of the panel's owner**, even though they wrote it:

- Somebody **takes** it: the server gets a copy, and it acts for whoever pressed the button. If they may not do one of its steps, they cannot take it.
- It **came with a new server**: it acts for whoever owns that server at the moment it runs. When somebody edits it or switches it on, it acts for that person.

The rights are asked when the rule is taken, at every start and before every step, like those of any other rule, and the plan and the limits of the server
count too. So it can never do more than the server's owner could do by hand. Servers that exist already are given nothing: people take the rule there.
When you change a ready rule, whoever uses it sees both versions next to each other and takes the new one or keeps theirs. When you delete it, they keep
their rule. Everybody who may take a ready rule can read all of it, so put no key of your own into it.

## Servers nobody uses

Admin, Automation, "Unused servers". A server counts as unused while its processor and its network stay below what you choose, for as long as you choose. The
network is the difference between two looks a minute apart; one busy minute, such as a save of the world, is forgiven, a second one within five minutes is not.
Begin with "Only watch": nothing is stopped, and after some days the page says what stopping would have saved.

- The rule that names both the egg and the node of a server counts first, then the one that names its egg, then its node, then the one for all. "Never stop" is for exceptions.
- People see the warning above the console, in the game if you write a command for it, and by mail if you want. "Keep it on" holds the server for as long as you allow.
- Players, somebody who did something in the panel in the last ten minutes, a backup, a rule or another extension at work postpone it.
- The time begins anew whenever the server is started. If its node counts no traffic for it, as with the network of the machine itself, nobody knows, and it is never stopped.
- A server that was started again three times in a day is left alone. It is stopped the normal way, never killed.
- Hours saved run from the stop to the next start, at most seven days for each stop. Memory is what the server really used at that moment.

## Settings

Admin, Extensions, Automation:

| Setting | At the start | |
| --- | --- | --- |
| Rules per server | 20 | Rules that are there already stay |
| Shortest pause, in minutes | 5 | Between two times of the same rule |
| What rules may do | everything | A step that is not allowed any more ends the rule there and says so |
| Rules may wait for a text in the console | on | See below for what it costs |
| Most answers of one rule in an hour | 20 | One that runs more often is switched off, and the owner of the server gets an email |
| Keep the history, in days | 30 | And no more than 200 entries of each rule |

## Rights

| Right | |
| --- | --- |
| `ext.automation.view` | See the rules and their history |
| `ext.automation.manage` | Make, change, switch and delete rules, files with rules, schedules |
| `ext.automation.run` | Run a rule by hand and stop it |

A rule can only do what the person who saved it last, or switched it on last, may do on this server: console, power, backups, files. That is asked again at
every run and before every step. If the person was removed or lost a right, the rule switches itself off and says so, and the owner gets an email.

## What leaves your panel

Nothing by itself. While a rule waits for updates of a game from Steam, the panel asks `api.steamcmd.net` for the newest build, with nothing but the number of
the game, at most every 15 minutes for each game. Otherwise only a step "Call a web address" calls the address a person wrote into it, from the panel, over https, never an address inside your own
network, without following it elsewhere. It sends the text and the headers of that step, or the name of the server, the rule and the time. A line of the console is sent only where you
write `{line}`; it is kept encrypted until that run ends, and the history has only the text the rule waited for. Emails go out the way your panel
sends its own. Addresses, headers and texts are stored encrypted and shown in full only to
somebody who edits the rule, because many of them are as good as a password. A file with rules contains them in plain text.

## Good to know

- **What it costs.** Once a minute each node that has servers with such rules gets one question for all of its servers. For the console, each running server
  with such a rule is asked for its last 100 lines three times a minute. More than about 100 lines in 20 seconds means that some are not seen; the page
  says so when that happened.
  All of this happens in the queue of the panel, so a node that does not answer never holds up the schedules of the panel; it is left out for a moment.
  A rule that asks whether the server is on is then left out that once, and its history says why.
- **Which steps can be tried again**: start, stop, backup, delete old files, copy, move, update, a file that is written anew, and web requests with GET, PUT or
  DELETE. Never a command, a message, a restart, a mail, another rule, a text added to a file, POST or PATCH, because doing those twice is not the same as
  once. It is only tried again when another try can help: the node or the service was silent or busy, not when a right or a file is missing.
- **Updates.** For games from Steam the build in the folder of the server is compared with the newest one of the same branch. For Minecraft the extension
  [Versions](https://github.com/bloxent/versions) knows and installs it. A rule starts once for each version. If its conditions say no, it asks again every
  15 minutes until they say yes, so "only at night" works. "Only tell me" can send messages and nothing else.
- **Files** are written up to 10,000 characters at a time and copied up to 1 GB. Nothing is replaced unless you say so, and a folder never is. Links are not followed.
- **A paused rule** stays with the person it acted for. If they lost a right meanwhile, it says so instead of running.
- **A warning comes first.** A rule at 04:00 that warns the players for ten minutes restarts at 04:10, and the sentence of the rule says that time.
- **Mails** go to whoever made the rule, at the address of their account, or to the owner of the server if you choose that. The panel itself does not confirm
  addresses. Mails about a rule that switched itself off or reached its limit go to the owner.
- **A crash** is not reported by the node, so it is concluded: the server went off, nobody stopped it in the panel or with a rule or schedule, and its last
  lines do not say goodbye. That takes two to three minutes. The node itself often starts a crashed server again before that. The start of
  the ready rule is then "Skipped", because the server is on already, and the mail goes out all the same.
- **Two changes within one minute** can be missed when the server is back in the same state, except a restart, which shows in its running time.
- **Players** are counted by Minecraft Java servers themselves, and for other games by the extension [Players](https://github.com/bloxent/players).
  A number that cannot be known is never taken for "nobody".
- **Somebody else at work.** Before a rule sends a command, switches the server, backs it up or deletes files, it waits while a backup, a schedule of the
  panel or one of our other extensions is busy with that server, for half an hour at most.
- **A rule that sets itself off**, directly or through another rule, is left out after a few rounds. "Run now" has the same hourly limit as a rule.
- **Going back** to 1.1 or 1.0 keeps the rules that need this version but leaves them switched off with nothing to run; this version finds them again as they were.
  Ready rules and the rules for unused servers do nothing there.
- **No rule runs beside itself**, and only one rule at a time switches a server on or off. Rules can call each other three deep and never in a circle.
- **Nothing is sent twice.** If the panel is interrupted in the middle of a step, the step is not repeated and the history says so.
- **When the queue of the panel is busy**, everything comes later: warnings before a restart say the time that is really left.
- If the panel was away for more than 10 minutes, a time is left out instead of being made up for.
- **Summer time**: a time that does not exist on that day comes an hour later, one that comes twice counts once.
- While a server is suspended, being installed or moved, its rules do nothing. If a node does not answer, a run waits about four minutes for it.
- **Old files** are deleted, not moved, unless the extension Trash is there to keep them. Only files directly in the folder you give, never folders, no more
  than 500 at once. Folders that are links are not followed, and the folders in which other extensions keep their things (`.trash`, `.backups-plus`, `.network`,
  `.rusttools`, `.worlds`, `.games`, `.market`, `.versions`) are closed to rules.
- **Backups.** At the limit a backup step fails, unless you choose that the oldest backup that is not locked makes room. A schedule you copy keeps
  doing what it did in the panel, which is to replace the oldest one; the dialog says so.
- **Players can write into the console** through the chat. For Minecraft, rules leave out what players write there, unless you switch that off. It knows the
  usual forms, not those of every chat plugin. For other games it is not known, and the page says so. Think twice before a text stops the server.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/bloxent/languages); the pages of this extension do not.

## Remove it

    blx remove automation

The rules and their history are deleted with it, and nothing is left on the servers. The lines in the activity log of the panel stay, and the
panel's list of failed jobs may show one line for a look that was still waiting. **Export your rules first** if
you want to keep them.

If you switched the extension off before, the panel does not tell it that it is being removed, and its tables stay. Switch it on again first, or delete them by hand:
`automation_sleeps`, `automation_quiet`, `automation_rests`, `automation_ready`, `automation_servers`, `automation_runs` and `automation_rules`, in this order, and in `migrations` the rows that end in `create_automation_tables`.

## Build it yourself

    blx dev

Tests: `tests/units.php` for times and checks, `tests/more.php` for conditions, branches and what 1.1 added, `tests/next.php` and `tests/second.php` for what 1.2 added, `tests/order.mjs` for moving steps, `tests/web.php` for the web step, `tests/keys.mjs` for words, `tests/rules.php` for every route and whole runs on a real panel and node, with a
server that only pretends to be the game.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
