using System;
using System.Collections.Generic;
using System.Configuration;
using System.Drawing;
using System.Drawing.Imaging;
using System.IO;
using System.Linq;
using System.Net;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Threading;
using System.Web.Script.Serialization;
using libzkfpcsharp;
using SourceAFIS;

// Written for the C# 5 compiler that ships with Windows, so no SDK is needed on the office PC.
internal static class FingerprintHelper
{
    private const string RealScanLibrary = "RS_SDK_64.dll";
    private const int WaitSeconds = 20;

    // SourceAFIS's own advice: 40 lets a wrong finger through about once in 10,000 tries.
    private const double MatchScore = 40;

    private static readonly object ReaderLock = new object();
    private static readonly List<FingerprintTemplate> Presses = new List<FingerprintTemplate>();
    private static readonly string Secret = ConfigurationManager.AppSettings["Secret"];
    private static readonly string[] AllowedOrigins =
        (ConfigurationManager.AppSettings["AllowedOrigins"] ?? "").Split(new[] { ',' }, StringSplitOptions.RemoveEmptyEntries);

    // Customer templates by "customer id:finger". Memory only, so a restart empties it and the next sync fills it again.
    private static readonly Dictionary<string, FingerprintTemplate> Customers = new Dictionary<string, FingerprintTemplate>();
    private static string customersSyncedAt;

    // Each new capture takes the next number. An older one still waiting sees that and stops.
    private static int latestCapture;

    // The open RealScan, or 0. A newer capture uses it to stop the one still waiting.
    private static volatile int realScan;

    // What the last reader check found, for a check that arrives while a capture holds the reader.
    private static volatile bool takesGroups;

    [DllImport(RealScanLibrary)]
    private static extern int RS_InitSDK(string configFile, int option, ref int deviceCount);

    [DllImport(RealScanLibrary)]
    private static extern int RS_InitDevice(int index, ref int device);

    [DllImport(RealScanLibrary)]
    private static extern int RS_ExitAllDevices();

    [DllImport(RealScanLibrary)]
    private static extern int RS_SetCaptureMode(int device, int mode, int option, [MarshalAs(UnmanagedType.I1)] bool withLed);

    [DllImport(RealScanLibrary)]
    private static extern int RS_StartCapture(int device, [MarshalAs(UnmanagedType.I1)] bool automatic, int timeout);

    [DllImport(RealScanLibrary)]
    private static extern int RS_AbortCapture(int device);

    [DllImport(RealScanLibrary)]
    private static extern int RS_TakeImageData(int device, int timeout, ref IntPtr image, ref int width, ref int height);

    [DllImport(RealScanLibrary)]
    private static extern int RS_TakeCurrentImageData(int device, int timeout, ref IntPtr image, ref int width, ref int height);

    [DllImport(RealScanLibrary)]
    private static extern void RS_FreeImageData(IntPtr image);

    // Cuts a picture of several fingers into one picture per finger. slapInfo is an array the library allocates.
    [DllImport(RealScanLibrary)]
    private static extern int RS_Segment4(
        IntPtr image, int width, int height, int slapType, ref int fingers, ref IntPtr slapInfo,
        ref IntPtr image1, ref int width1, ref int height1,
        ref IntPtr image2, ref int width2, ref int height2,
        ref IntPtr image3, ref int width3, ref int height3,
        ref IntPtr image4, ref int width4, ref int height4);

    // What the RealScan needs for each group of fingers that is pressed together: capture mode, slap type.
    private static readonly Dictionary<string, int[]> Groups = new Dictionary<string, int[]>
    {
        { "left_four", new[] { 4, 1 } },
        { "right_four", new[] { 5, 2 } },
        { "thumbs", new[] { 3, 4 } },
    };

    private sealed class Press
    {
        public FingerprintTemplate Template;
        public byte[] Pixels;
        public int Width;
        public int Height;
        public string Reader;
    }

    private sealed class HelperException : Exception
    {
        public HelperException(string code) : base(code) { }
    }

    private static int Main()
    {
        try
        {
            if (string.IsNullOrEmpty(Secret))
            {
                throw new InvalidOperationException("Secret is empty in the config file.");
            }

            // The RealScan library reads RS_SDK.ini from the current folder. Without it the reader calls a clean glass dirty.
            Environment.CurrentDirectory = AppDomain.CurrentDomain.BaseDirectory;

            string url = ConfigurationManager.AppSettings["ListenUrl"];
            if (!new Uri(url).IsLoopback)
            {
                throw new InvalidOperationException("ListenUrl must be a 127.0.0.1 address.");
            }

            var listener = new HttpListener();
            listener.Prefixes.Add(url.TrimEnd('/') + "/");
            listener.Start();

            while (true)
            {
                HttpListenerContext context = listener.GetContext();
                ThreadPool.QueueUserWorkItem(delegate { Handle(context); });
            }
        }
        catch (Exception exception)
        {
            Log(exception);
            return 1;
        }
    }

    private static void Handle(HttpListenerContext context)
    {
        try
        {
            string origin = context.Request.Headers["Origin"];
            if (origin == null || !AllowedOrigins.Contains(origin))
            {
                Reply(context, 403, Error("forbidden"));
                return;
            }

            context.Response.Headers["Access-Control-Allow-Origin"] = origin;
            context.Response.Headers["Access-Control-Allow-Headers"] = "Content-Type";
            context.Response.Headers["Vary"] = "Origin";

            string route = context.Request.HttpMethod + " " + context.Request.Url.AbsolutePath;
            if (context.Request.HttpMethod == "OPTIONS")
            {
                Reply(context, 200, new Dictionary<string, object>());
            }
            else if (route == "GET /health")
            {
                Reply(context, 200, Health());
            }
            else if (route == "POST /identify")
            {
                Reply(context, 200, Identify(ReadBody(context)));
            }
            else if (route == "POST /enroll")
            {
                Reply(context, 200, Enroll(ReadBody(context)));
            }
            else if (route == "GET /sync")
            {
                lock (Customers)
                {
                    Reply(context, 200, new Dictionary<string, object> { { "synced_at", customersSyncedAt } });
                }
            }
            else if (route == "POST /sync")
            {
                Reply(context, 200, Sync(ReadBody(context)));
            }
            else if (route == "POST /capture")
            {
                Reply(context, 200, Capture(ReadBody(context)));
            }
            else if (route == "POST /match")
            {
                Reply(context, 200, Match());
            }
            else
            {
                Reply(context, 404, Error("not_found"));
            }
        }
        catch (HelperException exception)
        {
            TryReply(context, 200, Error(exception.Message));
        }
        catch (Exception exception)
        {
            Log(exception);
            TryReply(context, 500, Error("failed"));
        }
    }

    // "groups" is true when the reader can take several fingers in one press. Only the RealScan can.
    private static Dictionary<string, object> Health()
    {
        // The lock is taken only while a capture is using the reader.
        if (!Monitor.TryEnter(ReaderLock))
        {
            return new Dictionary<string, object> { { "reader", true }, { "groups", takesGroups } };
        }

        try
        {
            takesGroups = HasRealScan();
            if (takesGroups)
            {
                return new Dictionary<string, object> { { "reader", true }, { "groups", true } };
            }

            zkfp2.Init();
            return new Dictionary<string, object> { { "reader", zkfp2.GetDeviceCount() > 0 }, { "groups", false } };
        }
        finally
        {
            zkfp2.Terminate();
            Monitor.Exit(ReaderLock);
        }
    }

    private static bool HasRealScan()
    {
        try
        {
            int count = 0;
            return RS_InitSDK(null, 1, ref count) == 0 && count > 0;
        }
        catch (DllNotFoundException)
        {
            // This PC has no RealScan SDK, so it uses the ZK9500.
            return false;
        }
    }

    private static Dictionary<string, object> Identify(Dictionary<string, object> body)
    {
        var templates = ((System.Collections.IEnumerable)body["templates"]).Cast<Dictionary<string, object>>().ToList();
        string nonce = (string)body["nonce"];

        return WithPress(false, delegate(Press live)
        {
            var matcher = new FingerprintMatcher(live.Template);
            Dictionary<string, object> match = null;
            double best = MatchScore;

            foreach (Dictionary<string, object> candidate in templates)
            {
                double score = Score(matcher, (string)candidate["template"]);
                if (score >= best)
                {
                    best = score;
                    match = candidate;
                }
            }

            var result = new Dictionary<string, object> { { "nonce", nonce } };

            // Laravel refuses and logs a result that has no signature.
            if (match == null)
            {
                return result;
            }

            result["user_id"] = match["user_id"];
            result["slot"] = match["slot"];
            result["signature"] = Sign(match["user_id"] + "|" + match["slot"] + "|" + nonce + "|" + match["template"]);
            return result;
        });
    }

    private static double Score(FingerprintMatcher matcher, string stored)
    {
        try
        {
            return matcher.Match(new FingerprintTemplate(Convert.FromBase64String(stored)));
        }
        catch (Exception exception)
        {
            Log(new InvalidDataException("Skipped a stored template SourceAFIS cannot read. Enroll that finger again.", exception));
            return 0;
        }
    }

    private static Dictionary<string, object> Enroll(Dictionary<string, object> body)
    {
        int press = Convert.ToInt32(body["press"]);

        return WithPress(true, delegate(Press pressed)
        {
            FingerprintTemplate live = pressed.Template;

            if (press == 1)
            {
                Presses.Clear();
            }

            if (press != Presses.Count + 1)
            {
                throw new HelperException("failed");
            }

            if (Presses.Count > 0 && new FingerprintMatcher(live).Match(Presses[Presses.Count - 1]) < MatchScore)
            {
                throw new HelperException("different_finger");
            }

            Presses.Add(live);

            if (Presses.Count < 3)
            {
                return new Dictionary<string, object> { { "presses", Presses.Count } };
            }

            // SourceAFIS cannot merge presses, so keep the one that agrees best with the other two.
            FingerprintTemplate best = Presses
                .OrderByDescending(one => Presses.Where(other => other != one).Sum(other => new FingerprintMatcher(one).Match(other)))
                .First();
            Presses.Clear();

            return new Dictionary<string, object> { { "template", Convert.ToBase64String(best.ToByteArray()) } };
        });
    }

    private static Dictionary<string, object> Sync(Dictionary<string, object> body)
    {
        var ids = new HashSet<string>(((System.Collections.IEnumerable)body["ids"]).Cast<object>().Select(id => (string)id));
        var changed = new Dictionary<string, FingerprintTemplate>();

        // Reading a template is the slow part, so it happens before the cache is locked.
        foreach (Dictionary<string, object> row in ((System.Collections.IEnumerable)body["changed"]).Cast<Dictionary<string, object>>())
        {
            try
            {
                changed[(string)row["id"]] = new FingerprintTemplate(Convert.FromBase64String((string)row["template"]));
            }
            catch (Exception exception)
            {
                Log(new InvalidDataException("Skipped customer finger " + row["id"] + ", SourceAFIS cannot read it. Take that finger again.", exception));
            }
        }

        lock (Customers)
        {
            foreach (KeyValuePair<string, FingerprintTemplate> one in changed)
            {
                Customers[one.Key] = one.Value;
            }

            // A finger that was deleted or marked missing is no longer in the list.
            foreach (string gone in Customers.Keys.Where(id => !ids.Contains(id)).ToList())
            {
                Customers.Remove(gone);
            }

            customersSyncedAt = (string)body["synced_at"];
            return new Dictionary<string, object> { { "count", Customers.Count } };
        }
    }

    private static Dictionary<string, object> Capture(Dictionary<string, object> body)
    {
        object value;
        string exclude = body.TryGetValue("exclude", out value) ? value as string : null;
        string group = body.TryGetValue("group", out value) ? value as string : null;

        if (group == null)
        {
            return WithPress(true, delegate(Press live) { return Captured(live, exclude); });
        }

        // The fingers the page expects in this press, from left to right on the glass. A missing finger is left out.
        List<object> expected = ((System.Collections.IEnumerable)body["fingers"]).Cast<object>().ToList();
        if (!Groups.ContainsKey(group) || expected.Count < 1 || expected.Count > (group == "thumbs" ? 2 : 4))
        {
            throw new HelperException("failed");
        }

        return WithReader(delegate(int capture)
        {
            if (!HasRealScan())
            {
                throw new HelperException("one_finger_reader");
            }

            // One finger left in the group is an ordinary one finger press.
            List<Press> presses = expected.Count == 1
                ? RealScanPress(capture, true, 2, 0, 1)
                : RealScanPress(capture, true, Groups[group][0], Groups[group][1], expected.Count);

            var fingers = new List<object>();
            for (int index = 0; index < presses.Count; index++)
            {
                Dictionary<string, object> finger = Captured(presses[index], exclude);
                finger["finger"] = expected[index];
                fingers.Add(finger);
            }

            return new Dictionary<string, object> { { "fingers", fingers } };
        });
    }

    private static Dictionary<string, object> Captured(Press live, string exclude)
    {
        var result = new Dictionary<string, object>
        {
            { "template", Convert.ToBase64String(live.Template.ToByteArray()) },
            { "image", Convert.ToBase64String(Png(live)) },
            { "reader", live.Reader },
        };

        string match = BestCustomer(live.Template, exclude);
        if (match != null)
        {
            result["match"] = match;
        }

        return result;
    }

    private static Dictionary<string, object> Match()
    {
        return WithPress(false, delegate(Press live)
        {
            var result = new Dictionary<string, object>();
            string match = BestCustomer(live.Template, null);
            if (match != null)
            {
                result["id"] = match;
            }

            return result;
        });
    }

    // The id of the cached finger that fits best, or null. Ids that start with exclude are the customer being registered.
    private static string BestCustomer(FingerprintTemplate live, string exclude)
    {
        List<KeyValuePair<string, FingerprintTemplate>> candidates;
        lock (Customers)
        {
            candidates = Customers.ToList();
        }

        var matcher = new FingerprintMatcher(live);
        string match = null;
        double best = MatchScore;

        foreach (KeyValuePair<string, FingerprintTemplate> candidate in candidates)
        {
            if (!string.IsNullOrEmpty(exclude) && candidate.Key.StartsWith(exclude, StringComparison.Ordinal))
            {
                continue;
            }

            double score = matcher.Match(candidate.Value);
            if (score >= best)
            {
                best = score;
                match = candidate.Key;
            }
        }

        return match;
    }

    // The same grey pixels the template was made from.
    private static byte[] Png(Press press)
    {
        using (var bitmap = new Bitmap(press.Width, press.Height, PixelFormat.Format8bppIndexed))
        {
            ColorPalette palette = bitmap.Palette;
            for (int shade = 0; shade < 256; shade++)
            {
                palette.Entries[shade] = Color.FromArgb(shade, shade, shade);
            }

            bitmap.Palette = palette;

            BitmapData data = bitmap.LockBits(new Rectangle(0, 0, press.Width, press.Height), ImageLockMode.WriteOnly, PixelFormat.Format8bppIndexed);
            try
            {
                // Bitmap rows are padded to four bytes, so copy row by row.
                for (int row = 0; row < press.Height; row++)
                {
                    Marshal.Copy(press.Pixels, row * press.Width, IntPtr.Add(data.Scan0, row * data.Stride), press.Width);
                }
            }
            finally
            {
                bitmap.UnlockBits(data);
            }

            using (var stream = new MemoryStream())
            {
                bitmap.Save(stream, ImageFormat.Png);
                return stream.ToArray();
            }
        }
    }

    private static Dictionary<string, object> WithPress(bool waitForLift, Func<Press, Dictionary<string, object>> work)
    {
        return WithReader(delegate(int capture)
        {
            return work(HasRealScan() ? RealScanPress(capture, waitForLift, 2, 0, 1)[0] : ZkPress(capture, waitForLift));
        });
    }

    // Waits for the reader, stopping an older capture that still holds it. work gets this capture's number.
    private static Dictionary<string, object> WithReader(Func<int, Dictionary<string, object>> work)
    {
        int capture = Interlocked.Increment(ref latestCapture);

        while (!Monitor.TryEnter(ReaderLock, 200))
        {
            StopIfReplaced(capture);

            int waiting = realScan;
            if (waiting != 0)
            {
                RS_AbortCapture(waiting);
            }
        }

        try
        {
            return work(capture);
        }
        finally
        {
            Monitor.Exit(ReaderLock);
        }
    }

    private static void StopIfReplaced(int capture)
    {
        if (capture != Thread.VolatileRead(ref latestCapture))
        {
            throw new HelperException("timeout");
        }
    }

    private static Press NewPress(byte[] image, int width, int height, string reader)
    {
        return new Press
        {
            // Both readers scan at 500 DPI.
            Template = new FingerprintTemplate(new FingerprintImage(width, height, image, new FingerprintImageOptions { Dpi = 500 })),
            Pixels = image,
            Width = width,
            Height = height,
            Reader = reader,
        };
    }

    // Mode 2 is one flat finger and gives one press. A group mode gives one press per finger, from left to right.
    private static List<Press> RealScanPress(int capture, bool waitForLift, int mode, int slapType, int fingers)
    {
        try
        {
            int device = 0;
            int opened;
            for (int attempt = 0; (opened = RS_InitDevice(0, ref device)) != 0; attempt++)
            {
                if (attempt == 5)
                {
                    Log(new IOException("RealScan did not open, status " + opened + "."));

                    // -115 is a dirty glass, -116 a finger already on it, -117 too much light. The reader is there.
                    throw new HelperException(opened <= -115 && opened >= -117 ? "glass_not_clear" : "no_reader");
                }

                Thread.Sleep(500);
            }

            realScan = device;
            RS_SetCaptureMode(device, mode, 0, true);

            Press whole = RealScanCapture(device, capture);
            if (waitForLift)
            {
                WaitForRealScanLift(device);
            }

            return mode == 2 ? new List<Press> { whole } : Segment(whole, slapType, fingers);
        }
        finally
        {
            realScan = 0;
            RS_ExitAllDevices();
        }
    }

    private static Press RealScanCapture(int device, int capture)
    {
        DateTime deadline = DateTime.UtcNow.AddSeconds(WaitSeconds);
        bool unclear = false;
        int blocked = 0;

        while (DateTime.UtcNow < deadline)
        {
            StopIfReplaced(capture);

            IntPtr image = IntPtr.Zero;
            int width = 0;
            int height = 0;

            try
            {
                int timeout = Math.Max(1000, (int)(deadline - DateTime.UtcNow).TotalMilliseconds);
                int status = RS_TakeImageData(device, timeout, ref image, ref width, ref height);
                if (status == 0)
                {
                    return NewPress(CopyImage(image, width, height), width, height, "realscan");
                }

                // -115 is a dirty glass and -116 a finger already on it. Lifting the finger clears both.
                if (status == -115 || status == -116)
                {
                    if (++blocked == 10)
                    {
                        throw new HelperException("glass_not_clear");
                    }

                    Thread.Sleep(500);
                    continue;
                }

                // -200 to -299 are capture problems, such as -202 no finger. Below 0 otherwise, the reader is gone.
                if (status < 0 && (status > -200 || status < -299))
                {
                    Log(new IOException("RealScan stopped with status " + status + "."));
                    throw new HelperException("no_reader");
                }

                unclear |= status != -202 && status != -203;
            }
            finally
            {
                if (image != IntPtr.Zero)
                {
                    RS_FreeImageData(image);
                }
            }
        }

        throw new HelperException(unclear ? "poor_quality" : "timeout");
    }

    // Cuts a group press into its fingers, ordered from left to right on the glass.
    private static List<Press> Segment(Press whole, int slapType, int fingers)
    {
        var images = new IntPtr[4];
        var widths = new int[4];
        var heights = new int[4];
        IntPtr info = IntPtr.Zero;
        int found = 0;
        GCHandle pinned = GCHandle.Alloc(whole.Pixels, GCHandleType.Pinned);

        try
        {
            int status = RS_Segment4(
                pinned.AddrOfPinnedObject(), whole.Width, whole.Height, slapType, ref found, ref info,
                ref images[0], ref widths[0], ref heights[0],
                ref images[1], ref widths[1], ref heights[1],
                ref images[2], ref widths[2], ref heights[2],
                ref images[3], ref widths[3], ref heights[3]);

            // -218 is the other hand. -217 is fewer fingers than a full group, which is right when one is missing.
            if (status == -218)
            {
                throw new HelperException("wrong_hand");
            }

            if ((status != 0 && status != -217) || info == IntPtr.Zero)
            {
                throw new HelperException("poor_quality");
            }

            if (found != fingers)
            {
                throw new HelperException("wrong_count");
            }

            var cut = new List<KeyValuePair<int, Press>>();
            for (int index = 0; index < found; index++)
            {
                if (images[index] == IntPtr.Zero)
                {
                    throw new HelperException("poor_quality");
                }

                // RSSlapInfo is 14 ints: the finger type, then four corner points as x and y.
                int left = 0;
                for (int corner = 0; corner < 4; corner++)
                {
                    left += Marshal.ReadInt32(info, index * 56 + 4 + corner * 8);
                }

                byte[] pixels = CopyImage(images[index], widths[index], heights[index]);
                cut.Add(new KeyValuePair<int, Press>(left, NewPress(pixels, widths[index], heights[index], whole.Reader)));
            }

            return cut.OrderBy(one => one.Key).Select(one => one.Value).ToList();
        }
        finally
        {
            pinned.Free();

            foreach (IntPtr image in images.Where(image => image != IntPtr.Zero))
            {
                RS_FreeImageData(image);
            }

            if (info != IntPtr.Zero)
            {
                RS_FreeImageData(info);
            }
        }
    }

    // Stops one long press from counting as three.
    private static void WaitForRealScanLift(int device)
    {
        DateTime deadline = DateTime.UtcNow.AddSeconds(5);
        RS_StartCapture(device, false, 0);

        try
        {
            while (DateTime.UtcNow < deadline)
            {
                Thread.Sleep(100);

                IntPtr image = IntPtr.Zero;
                int width = 0;
                int height = 0;
                int status = RS_TakeCurrentImageData(device, 1000, ref image, ref width, ref height);
                if (image == IntPtr.Zero)
                {
                    continue;
                }

                // An empty glass is white. A finger covers tens of thousands of pixels.
                bool empty = status == 0 && CopyImage(image, width, height).Count(pixel => pixel < 128) < 5000;
                RS_FreeImageData(image);
                if (empty)
                {
                    return;
                }
            }
        }
        finally
        {
            RS_AbortCapture(device);
        }
    }

    private static byte[] CopyImage(IntPtr image, int width, int height)
    {
        var pixels = new byte[width * height];
        Marshal.Copy(image, pixels, 0, pixels.Length);
        return pixels;
    }

    private static Press ZkPress(int capture, bool waitForLift)
    {
        IntPtr device = IntPtr.Zero;

        try
        {
            // The first open after the reader sat idle can fail, so try for two seconds.
            for (int attempt = 0; device == IntPtr.Zero; attempt++)
            {
                if (attempt == 5)
                {
                    throw new HelperException("no_reader");
                }

                if (attempt > 0)
                {
                    zkfp2.Terminate();
                    Thread.Sleep(500);
                }

                zkfp2.Init();
                device = zkfp2.GetDeviceCount() > 0 ? zkfp2.OpenDevice(0) : IntPtr.Zero;
            }

            int width = ReadParameter(device, 1);
            int height = ReadParameter(device, 2);
            var image = new byte[width * height];

            ZkCapture(device, image, capture);
            Press live = NewPress(image, width, height, "zk9500");
            if (waitForLift)
            {
                WaitForZkLift(device, image.Length);
            }

            return live;
        }
        finally
        {
            if (device != IntPtr.Zero)
            {
                zkfp2.CloseDevice(device);
            }

            zkfp2.Terminate();
        }
    }

    private static void ZkCapture(IntPtr device, byte[] image, int capture)
    {
        DateTime deadline = DateTime.UtcNow.AddSeconds(WaitSeconds);
        bool unclear = false;

        while (DateTime.UtcNow < deadline)
        {
            StopIfReplaced(capture);

            int status = ZkAcquire(device, image);
            if (status == zkfperrdef.ZKFP_ERR_OK)
            {
                return;
            }

            unclear |= status == zkfperrdef.ZKFP_ERR_EXTRACT_FP;
            Thread.Sleep(100);
        }

        throw new HelperException(unclear ? "poor_quality" : "timeout");
    }

    // Stops one long press from counting as three.
    private static void WaitForZkLift(IntPtr device, int imageSize)
    {
        var image = new byte[imageSize];
        DateTime deadline = DateTime.UtcNow.AddSeconds(5);
        int empty = 0;

        while (empty < 3 && DateTime.UtcNow < deadline)
        {
            empty = ZkAcquire(device, image) == zkfperrdef.ZKFP_ERR_OK ? 0 : empty + 1;
            Thread.Sleep(100);
        }
    }

    // Only the image is used. The ZK template is dropped.
    private static int ZkAcquire(IntPtr device, byte[] image)
    {
        var template = new byte[2048];
        int size = template.Length;
        return zkfp2.AcquireFingerprint(device, image, template, ref size);
    }

    private static int ReadParameter(IntPtr device, int code)
    {
        var value = new byte[4];
        int size = value.Length;
        zkfp2.GetParameters(device, code, value, ref size);
        return BitConverter.ToInt32(value, 0);
    }

    private static string Sign(string message)
    {
        using (var hmac = new HMACSHA256(Encoding.UTF8.GetBytes(Secret)))
        {
            return BitConverter.ToString(hmac.ComputeHash(Encoding.UTF8.GetBytes(message))).Replace("-", "").ToLowerInvariant();
        }
    }

    private static Dictionary<string, object> ReadBody(HttpListenerContext context)
    {
        using (var reader = new StreamReader(context.Request.InputStream, Encoding.UTF8))
        {
            return Json().Deserialize<Dictionary<string, object>>(reader.ReadToEnd());
        }
    }

    // The default limit is 2 MB. A sync of every customer template and a finger picture are both larger.
    private static JavaScriptSerializer Json()
    {
        return new JavaScriptSerializer { MaxJsonLength = int.MaxValue };
    }

    private static Dictionary<string, object> Error(string code)
    {
        return new Dictionary<string, object> { { "error", code } };
    }

    private static void Reply(HttpListenerContext context, int status, Dictionary<string, object> body)
    {
        byte[] bytes = Encoding.UTF8.GetBytes(Json().Serialize(body));
        context.Response.StatusCode = status;
        context.Response.ContentType = "application/json";
        context.Response.OutputStream.Write(bytes, 0, bytes.Length);
        context.Response.Close();
    }

    private static void TryReply(HttpListenerContext context, int status, Dictionary<string, object> body)
    {
        try
        {
            Reply(context, status, body);
        }
        catch (Exception)
        {
            // The browser closed the page while the reader was waiting.
        }
    }

    private static void Log(Exception exception)
    {
        lock (Presses)
        {
            File.AppendAllText(
                Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "error.log"),
                DateTime.Now.ToString("s") + " " + exception + Environment.NewLine);
        }
    }
}
