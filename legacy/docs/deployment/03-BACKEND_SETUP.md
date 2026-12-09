# 🔧 Backend Setup - Google Cloud

Complete guide for deploying backend to Google Cloud (Cloud Run).

---

## 📋 Prerequisites

- [ ] Google Cloud account (free tier: https://console.cloud.google.com)
- [ ] Google Cloud CLI installed
- [ ] Backend folder prepared
- [ ] MySQL database ready (Cloud SQL)

---

## 🚀 Step-by-Step Setup

### Step 1: Install Google Cloud CLI

Download: https://cloud.google.com/sdk/docs/install

After installation:
```bash
gcloud auth login
gcloud config set project YOUR-PROJECT-ID
```

### Step 2: Create Cloud SQL Instance

In Google Cloud Console:

1. Navigate to **SQL**
2. Click **Create Instance**
3. Choose **MySQL**
4. Configuration:
   - Instance ID: `meal-db-instance`
   - Password: Create strong password
   - Region: `us-central1`
5. Create instance
6. Wait for instance to be ready
7. Get instance IP address (Public IP)

### Step 3: Create Database & User

```bash
# Connect to database
gcloud sql connect meal-db-instance --user=root

# Create database
CREATE DATABASE meal_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# Create user (optional)
CREATE USER 'qlba_user'@'%' IDENTIFIED BY 'strong-password-here';
GRANT ALL PRIVILEGES ON meal_db.* TO 'qlba_user'@'%';
FLUSH PRIVILEGES;

# Exit
EXIT;
```

### Step 4: Prepare Backend Files

Ensure you have `backend/` folder with:
```
backend/
├── api/
│   ├── get_menu_list.php
│   ├── save_menu.php
│   └── ... (all PHP files)
├── database/
│   └── schema.sql (if exists)
├── public/
│   └── index.php         ← Entry point (routes all requests)
├── Dockerfile            ← For Cloud Run
├── .env.production       ← Configuration
└── .gitignore
```

### Step 5: Configure Environment

Edit `backend/.env.production`:
```env
DB_HOST=CLOUD-SQL-INSTANCE-IP    # Get from Cloud Console
DB_NAME=meal_db
DB_USER=root
DB_PASS=your-database-password
API_BASE_URL=https://api.yourdomain.com
APP_ENV=production
APP_DEBUG=false
```

### Step 6: Update Database Schema (if needed)

If you have a schema file:
```bash
gcloud sql import sql meal-db-instance \
  gs://your-bucket/schema.sql \
  --database=meal_db
```

Or manually:
```bash
gcloud sql connect meal-db-instance --user=root
# Then run CREATE TABLE statements
```

### Step 7: Create Dockerfile

Create `backend/Dockerfile`:
```dockerfile
FROM php:8.1-apache

RUN apt-get update && apt-get install -y \
    libpq-dev \
    && docker-php-ext-install pdo_mysql

RUN a2enmod rewrite
COPY . /var/www/html
WORKDIR /var/www/html

RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf

EXPOSE 8080
CMD ["apache2-foreground"]
```

### Step 8: Deploy to Cloud Run

```bash
cd backend

gcloud run deploy meal-system-api \
  --source . \
  --platform managed \
  --region us-central1 \
  --allow-unauthenticated \
  --set-env-vars DB_HOST=YOUR-INSTANCE-IP,DB_NAME=meal_db,DB_USER=root,DB_PASS=password
```

✅ **Result:** Get Cloud Run URL

### Step 9: Test Backend

```bash
# Test database connection
curl https://YOUR-CLOUD-RUN-URL/db_status.php

# Should return:
# {"status":"success","message":"Database connected"}
```

---

## 🔒 Security Setup

### Cloud SQL Security

1. **Use Private IP (Recommended)**
   - No public access to database
   - Cloud Run connects via Cloud SQL Proxy

2. **Enable Cloud SQL Auth proxy**
   ```bash
   gcloud sql connect meal-db-instance \
     --user=root \
     --quiet
   ```

3. **Set DB_HOST correctly**
   ```
   Private IP: /cloudsql/PROJECT:REGION:INSTANCE
   Public IP: Direct IP address
   ```

### CORS Configuration

Update `backend/public/index.php`:
```php
$allowed_origins = [
    'https://yourdomain.vercel.app',
    'https://yourdomain.com',
    'https://www.yourdomain.com'
];
```

### Environment Variables

Never commit `.env.production` to git:
```bash
echo ".env.production" >> .gitignore
```

---

## 🔄 After Deployment

### Monitor Logs

```bash
# Real-time logs
gcloud logging read --tail \
  --format="table(severity, jsonPayload.message)"

# Filter by service
gcloud logging read "resource.service=meal-system-api" \
  --limit 100
```

### Update Code

```bash
# Make changes
git add .
git commit -m "Fix API endpoint"
git push

# Redeploy
gcloud run deploy meal-system-api --source .
```

### Check Database

```bash
gcloud sql connect meal-db-instance --user=root
SHOW DATABASES;
SELECT * FROM meal_db.users;
```

---

## 📝 Environment Variables

| Variable | Purpose | Example |
|----------|---------|---------|
| DB_HOST | Database location | /cloudsql/project:region:instance |
| DB_NAME | Database name | meal_db |
| DB_USER | Database user | root |
| DB_PASS | Database password | strong-password |
| API_BASE_URL | API endpoint | https://api.yourdomain.com |
| APP_ENV | Environment | production |
| APP_DEBUG | Debug mode | false |

---

## 🆘 Troubleshooting

### Database Connection Error
```
Check Cloud SQL instance is running
Check DB credentials correct
Check instance IP/connection string
Test locally first
```

### 404 API Not Found
```
Check backend/public/index.php exists
Check API endpoint exists in api/ folder
Check routing rules correct
```

### Timeout Error
```
Check Cloud Run memory setting
Increase timeout in settings
Check database performance
```

### CORS Error
```
Check allowed_origins in public/index.php
Verify Vercel domain added
Redeploy backend
```

---

## ✅ Verification

- [ ] Cloud SQL instance running
- [ ] Database created: `meal_db`
- [ ] Backend deployed to Cloud Run
- [ ] API responds to requests
- [ ] Database connection successful
- [ ] CORS headers present

---

## 📊 Cloud Run Configuration

### View Settings
```bash
gcloud run services describe meal-system-api \
  --region us-central1
```

### Increase Memory
```bash
gcloud run deploy meal-system-api \
  --memory=2Gi \
  --region us-central1
```

### Set Concurrency
```bash
gcloud run deploy meal-system-api \
  --concurrency=100 \
  --region us-central1
```

---

## 💡 Pro Tips

1. **Use Private IP** for Cloud SQL (more secure)
2. **Set up Cloud Armor** for DDoS protection
3. **Enable logging** for debugging
4. **Monitor costs** in Google Cloud Console
5. **Backup database** regularly

---

## 📞 Helpful Links

- [Cloud Run Docs](https://cloud.google.com/run/docs)
- [Cloud SQL Docs](https://cloud.google.com/sql/docs)
- [Cloud CLI Reference](https://cloud.google.com/cli/docs)
- [Pricing Calculator](https://cloud.google.com/products/calculator)

---

## 🎯 Next Steps

- [02-FRONTEND_SETUP.md](02-FRONTEND_SETUP.md) - Setup frontend
- [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md) - Verify everything
- [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Fix issues
