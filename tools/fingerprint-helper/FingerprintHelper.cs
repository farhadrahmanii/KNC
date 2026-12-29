using System;
using System.Collections.Generic;
using System.Configuration;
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

    // Each new capture takes the next number. An older one still waiting sees that and stops.
    private static int latestCapture;

    // The open RealScan, or 0. A newer capture uses it to stop the one still waiting.
    private static volatile int realScan;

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
                Reply(context, 200, new Dictionary<string, object> { { "reader", HasReader() } });
            }
            else if (route == "POST /identify")
            {
                Reply(context, 200, Identify(ReadBody(context)));
            }
            else if (route == "POST /enroll")
            {
                Reply(context, 200, Enroll(ReadBody(context)));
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

    private static bool HasReader()
    {
        // The lock is taken only while a capture is using the reader.
        if (!Monitor.TryEnter(ReaderLock))
        {
            return true;
        }

        try
        {
            if (HasRealScan())
            {
                return true;
            }

            zkfp2.Init();
            return zkfp2.GetDeviceCount() > 0;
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

        return WithPress(false, delegate(FingerprintTemplate live)
        {
            var matcher = new FingerprintMatcher(live);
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

        return WithPress(true, delegate(FingerprintTemplate live)
        {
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

    private static Dictionary<string, object> WithPress(bool waitForLift, Func<FingerprintTemplate, Dictionary<string, object>> work)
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
            return work(HasRealScan() ? RealScanPress(capture, waitForLift) : ZkPress(capture, waitForLift));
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

    private static FingerprintTemplate Template(byte[] image, int width, int height)
    {
        // Both readers scan at 500 DPI.
        return new FingerprintTemplate(new FingerprintImage(width, height, image, new FingerprintImageOptions { Dpi = 500 }));
    }

    private static FingerprintTemplate RealScanPress(int capture, bool waitForLift)
    {
        try
        {
            int device = 0;
            for (int attempt = 0; RS_InitDevice(0, ref device) != 0; attempt++)
            {
                if (attempt == 5)
                {
                    throw new HelperException("no_reader");
                }

                Thread.Sleep(500);
            }

            realScan = device;
            RS_SetCaptureMode(device, 2, 0, true); // 2 is one flat finger.

            FingerprintTemplate live = RealScanCapture(device, capture);
            if (waitForLift)
            {
                WaitForRealScanLift(device);
            }

            return live;
        }
        finally
        {
            realScan = 0;
            RS_ExitAllDevices();
        }
    }

    private static FingerprintTemplate RealScanCapture(int device, int capture)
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
                    return Template(CopyImage(image, width, height), width, height);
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

    private static FingerprintTemplate ZkPress(int capture, bool waitForLift)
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
            FingerprintTemplate live = Template(image, width, height);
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
            return new JavaScriptSerializer().Deserialize<Dictionary<string, object>>(reader.ReadToEnd());
        }
    }

    private static Dictionary<string, object> Error(string code)
    {
        return new Dictionary<string, object> { { "error", code } };
    }

    private static void Reply(HttpListenerContext context, int status, Dictionary<string, object> body)
    {
        byte[] bytes = Encoding.UTF8.GetBytes(new JavaScriptSerializer().Serialize(body));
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
