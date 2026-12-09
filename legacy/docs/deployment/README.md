# 📚 QLBA Deployment Documentation

## 🎯 Quick Navigation

Welcome! This folder contains everything you need to deploy QLBA to Vercel (Frontend) + Google Cloud (Backend).

### 📖 Start Here (Choose Your Path)

#### ⚡ **I just want to deploy quickly**
👉 Read [**01-QUICK_START.md**](01-QUICK_START.md) (5 minutes)
- 5 simple steps
- Copy-paste commands
- Quick verification

#### 📖 **I want to understand the full process**
👉 Read [**INDEX_DETAILED.md**](INDEX_DETAILED.md) (20 minutes)
- Complete architecture overview
- Step-by-step explanation
- Why each step matters

#### 🛠️ **I'm already familiar with deployment**
👉 Go directly to:
- [**02-FRONTEND_SETUP.md**](02-FRONTEND_SETUP.md) - Vercel configuration
- [**03-BACKEND_SETUP.md**](03-BACKEND_SETUP.md) - Google Cloud setup
- [**04-DEPLOYMENT_CHECKLIST.md**](04-DEPLOYMENT_CHECKLIST.md) - Verification steps

#### ❓ **Something went wrong**
👉 Check [**05-TROUBLESHOOTING.md**](05-TROUBLESHOOTING.md)
- Common errors & fixes
- Debugging tips
- Support resources

---

## 📁 Folder Structure

```
docs/deployment/
├── README.md (this file)
├── INDEX_DETAILED.md              ← Full guide
├── 01-QUICK_START.md              ← 5-step deployment
├── 02-FRONTEND_SETUP.md           ← Vercel configuration
├── 03-BACKEND_SETUP.md            ← Google Cloud setup
├── 04-DEPLOYMENT_CHECKLIST.md     ← Verification
├── 05-TROUBLESHOOTING.md          ← Error fixes
│
├── configs/                        ← Configuration files
│   ├── .env.example               ← Copy & customize
│   ├── .env.local                 ← Local development
│   ├── .env.production            ← Production template
│   ├── vercel.json                ← Vercel config
│   ├── Dockerfile                 ← Cloud Run
│   └── app.yaml                   ← App Engine
│
├── scripts/                        ← Automation scripts
│   ├── setup-deploy-structure.ps1 ← Windows organizer
│   ├── setup-deploy-structure.sh  ← Linux/Mac organizer
│   ├── update-html-env.ps1        ← Windows HTML updater
│   └── update-html-env.sh         ← Linux/Mac HTML updater
│
└── frontend-env/                   ← Frontend configuration
    ├── FRONTEND_ENV_QUICK_START.md
    ├── FRONTEND_ENV_SETUP.md
    └── FRONTEND_API_MIGRATION.md
```

---

## 🚀 Recommended Reading Order

1. **First Time?**
   ```
   01-QUICK_START.md (5 min)
     ↓
   02-FRONTEND_SETUP.md (15 min)
     ↓
   03-BACKEND_SETUP.md (15 min)
     ↓
   04-DEPLOYMENT_CHECKLIST.md (follow along)
   ```

2. **Need Details?**
   ```
   INDEX_DETAILED.md (read all)
     ↓
   Review specific docs as needed
   ```

3. **Stuck?**
   ```
   05-TROUBLESHOOTING.md (find your error)
     ↓
   Follow solution steps
   ```

---

## 📊 Quick Reference

| Need | File | Time |
|------|------|------|
| **Fast deployment** | 01-QUICK_START.md | 5 min |
| **Understand everything** | INDEX_DETAILED.md | 20 min |
| **Setup Vercel** | 02-FRONTEND_SETUP.md | 15 min |
| **Setup Google Cloud** | 03-BACKEND_SETUP.md | 15 min |
| **Check my work** | 04-DEPLOYMENT_CHECKLIST.md | 30 min |
| **Fix an error** | 05-TROUBLESHOOTING.md | varies |
| **API configuration** | frontend-env/FRONTEND_ENV_SETUP.md | 10 min |

---

## 🛠️ Using Configuration Files

### Environment Configuration

**Development (Local):**
```bash
cp configs/.env.local .env.local
# Update with your local settings
```

**Production (Vercel):**
```bash
cp configs/.env.production .env.production
# Update with production settings
```

### Vercel Configuration

```bash
cp configs/vercel.json frontend/vercel.json
```

### Docker Configuration (Cloud Run)

```bash
cp configs/Dockerfile backend/Dockerfile
```

---

## 🔄 Using Automation Scripts

### Organize Frontend/Backend Files

**Windows:**
```powershell
.\scripts\setup-deploy-structure.ps1
```

**Mac/Linux:**
```bash
bash scripts/setup-deploy-structure.sh
```

### Update HTML Files for Environment Configuration

**Windows:**
```powershell
.\scripts\update-html-env.ps1
```

**Mac/Linux:**
```bash
bash scripts/update-html-env.sh
```

---

## ✅ Pre-Deployment Checklist

Before you start:
- [ ] GitHub account ready
- [ ] Vercel account ready (https://vercel.com)
- [ ] Google Cloud account ready (https://console.cloud.google.com)
- [ ] Read 01-QUICK_START.md
- [ ] Have your domain ready (optional)

---

## 🎯 The 3-Phase Deployment

### Phase 1: Preparation (30 min)
```
Set up Google Cloud project
  ↓
Create Cloud SQL instance
  ↓
Prepare backend folder
```

### Phase 2: Backend Deployment (20 min)
```
Upload to Google Cloud
  ↓
Deploy to Cloud Run
  ↓
Test API
```

### Phase 3: Frontend Deployment (15 min)
```
Set Vercel environment variables
  ↓
Deploy to Vercel
  ↓
Test frontend
```

**Total Time: ~1 hour first time**

---

## 📞 Document Quick Links

### Backend & Deployment
- [Complete Backend Guide](03-BACKEND_SETUP.md)
- [Docker Configuration](configs/Dockerfile)
- [App Engine Configuration](configs/app.yaml)

### Frontend & API
- [Vercel Setup](02-FRONTEND_SETUP.md)
- [Vercel Configuration](configs/vercel.json)
- [API Environment Setup](frontend-env/FRONTEND_ENV_SETUP.md)
- [API Migration Guide](frontend-env/FRONTEND_API_MIGRATION.md)

### Troubleshooting & Verification
- [Troubleshooting Guide](05-TROUBLESHOOTING.md)
- [Deployment Checklist](04-DEPLOYMENT_CHECKLIST.md)

---

## 🎓 Key Concepts

### CORS (Cross-Origin Resource Sharing)
Frontend on Vercel calls API on Google Cloud - requires proper CORS headers. 
See: Backend setup section

### Environment Variables
Different configuration for dev/prod environments.
See: configs/ folder

### Entry Point (public/index.php)
Routes all API requests to correct PHP files.
See: 03-BACKEND_SETUP.md

---

## � Complete Documentation Set

All 6 main guides are now complete:

✅ **01-QUICK_START.md** - 5-step deployment overview
✅ **02-FRONTEND_SETUP.md** - Vercel configuration & deployment  
✅ **03-BACKEND_SETUP.md** - Google Cloud configuration & deployment
✅ **04-DEPLOYMENT_CHECKLIST.md** - Pre/during/post deployment verification
✅ **05-TROUBLESHOOTING.md** - 10+ common errors & solutions
✅ **INDEX_DETAILED.md** - Complete technical reference

### Supporting Documentation

✅ **configs/** folder - 5 configuration templates
✅ **scripts/** folder - Automation script documentation
✅ **frontend-env/** folder - Frontend environment configuration guides

---

## �💡 Pro Tips

1. **Start with Quick Start** if you're new
2. **Keep docs/deployment/ folder** for reference after deploy
3. **Use scripts/** to automate repetitive tasks
4. **Check Troubleshooting** before giving up
5. **Save environment variables** somewhere safe

---

## 📋 Document Details

| File | Purpose | Read Time |
|------|---------|-----------|
| 01-QUICK_START.md | 5-step deployment guide | 5 min |
| 02-FRONTEND_SETUP.md | Vercel frontend setup | 15 min |
| 03-BACKEND_SETUP.md | Google Cloud backend setup | 15 min |
| 04-DEPLOYMENT_CHECKLIST.md | Step-by-step checklist | 30 min |
| 05-TROUBLESHOOTING.md | Common issues & fixes | varies |
| INDEX_DETAILED.md | Complete detailed guide | 20 min |

---

## 🎉 Success Indicators

You're done when:
- ✅ Frontend loads on Vercel
- ✅ Backend API responds
- ✅ Can login with credentials
- ✅ Menu operations work
- ✅ No console errors
- ✅ All features functional

---

## 🔗 External Resources

### Google Cloud
- [Cloud Run Docs](https://cloud.google.com/run/docs)
- [Cloud SQL Docs](https://cloud.google.com/sql/docs)
- [Cloud CLI Docs](https://cloud.google.com/cli/docs)

### Vercel
- [Vercel Docs](https://vercel.com/docs)
- [Environment Variables](https://vercel.com/docs/projects/environment-variables)
- [Custom Domains](https://vercel.com/docs/concepts/projects/domains)

### Your Project
- QLBA README: ../README.md
- Original docs: See root folder

---

## 📝 Last Updated

- **Created:** 2024
- **Last Updated:** May 26, 2026
- **Version:** 1.0 Complete

---

## ❓ Still Have Questions?

1. **Check this folder first** - your answer is likely here
2. **Search the files** - use Ctrl+F to find topics
3. **Read Troubleshooting** - common issues are documented
4. **Check browser console** - JavaScript errors give clues
5. **Review logs** - Google Cloud and Vercel show detailed logs

---

## 🚀 Ready to Deploy?

👉 **Start here:** [01-QUICK_START.md](01-QUICK_START.md)

Good luck! You've got this! 💪
