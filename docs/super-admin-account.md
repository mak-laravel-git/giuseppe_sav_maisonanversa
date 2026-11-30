# Super Admin account তৈরি ও মোছা

Live site setup-এর জন্য অস্থায়ী super admin account বানানো এবং কাজ শেষে মুছে ফেলার command। Super admin admin panel-এর সব access পায়; আলাদা করে permission দিতে হয় না।

## Command

তৈরি:

```bash
php artisan maison:create-super-admin
```

মোছা:

```bash
php artisan maison:delete-super-admin --email=you@example.com
```

একাধিক অন্য super admin থাকলে, content কে পাবে তা বলে মোছা:

```bash
php artisan maison:delete-super-admin --email=you@example.com --heir=owner@example.com
```

## চালানোর আগে

- Code live server-এ deploy করা থাকতে হবে। না থাকলে command পাওয়া যাবে না।
- Command live server-এর (container) terminal-এ চালান। Password ও confirmation চায়, তাই terminal interactive হতে হবে।
- Command শুরুতে environment, database ও site URL দেখায়। Confirm করার আগে মিলিয়ে নিন।

## Account তৈরি

1. Create command চালান।
2. নাম ও email দিন। চাইলে আগেই `--name="Your Name" --email=you@example.com` দেওয়া যায়।
3. Password দুইবার লিখুন। লেখা screen-এ দেখা যাবে না। Production-এ লাগবে: কমপক্ষে ১২ অক্ষর, বড় ও ছোট হাতের অক্ষর, সংখ্যা, চিহ্ন, এবং আগে leak না হওয়া password।
4. `yes` লিখে confirm করুন।
5. `<site>/admin/login`-এ login করুন।

ওই email-এ আগে থেকে account থাকলে command থেমে যাবে, পুরনো account বদলাবে না।

## Account মোছা

1. আগে নিশ্চিত করুন যে স্থায়ী super admin আছে। না থাকলে create command দিয়ে বানান।
2. Delete command চালান।
3. দেখানো account ও content-এর তালিকা মিলিয়ে নিন।
4. পুরো email লিখে confirm করুন।

মোছার সময় account-এর community post, comment, নিজের host করা session, chat message, জমা দেওয়া score ইত্যাদি অন্য super admin-এর নামে চলে যায়। Account-টি Founding Circle register-এ থাকলে তার number খালি হয়ে যায়। **এটা undo করা যায় না।**

যা **হস্তান্তর হয় না**:

- Account-টির নিজের like, event RSVP, অন্যের session-এ নেওয়া seat, hide করা post ও notification মুছে যায়।
- Order ও return-এর history থাকে, কিন্তু ওই account যে কাজগুলো করেছিল সেখানে "কে করেছে" ফাঁকা হয়ে যায়।

"স্থায়ী super admin" বলতে এমন account যার email verified এবং যা বন্ধ (deactivated) নয়।

অস্থায়ী account যতদিন থাকবে, তার email-এ অন্য admin-দের মতো admin notification email (যেমন monitoring alert) যেতে পারে। তাই চালু আছে এমন email ব্যবহার করুন।

## Command থেমে গেলে

| বার্তা | কী করবেন |
| --- | --- |
| `is the only super admin` | আগে স্থায়ী super admin তৈরি করুন |
| `Choose who receives the content with --heir` | `--heir=<email>` যোগ করুন |
| `The --heir email must belong to another super admin` | তালিকার অন্য একটি super admin email দিন |
| `is not a super admin` | এই command শুধু super admin মোছে; email ঠিক আছে কিনা দেখুন |
| `No account uses the email` | Email-এর বানান দেখুন |

## Code কোথায়

- `app/Console/Commands/Accounts/CreateSuperAdminCommand.php`
- `app/Console/Commands/Accounts/DeleteSuperAdminCommand.php`
- `app/Services/Accounts/AdminContentHandover.php`
- `tests/Feature/SuperAdminCommandsTest.php`
